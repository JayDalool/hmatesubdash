<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Installation;
use App\Models\Product;
use App\Models\WebhookDelivery;
use App\Services\TicketWebhooks;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InstallationController extends Controller
{
    public function index()
    {
        $installations = Installation::with(['client', 'branch', 'product'])
            ->withCount(['deliveries as failed_deliveries_count' => fn ($q) => $q->where('status', 'failed')])
            ->orderBy('client_id')->orderBy('name')
            ->get();

        return view('installations.index', compact('installations'));
    }

    public function create(Request $request)
    {
        return view('installations.form', $this->formData(new Installation([
            'client_id' => $request->integer('client_id') ?: null,
            'status' => 'active',
            'product_id' => Product::whereIn('code', ['HMATE', 'hmate', 'H-MATE'])->value('id'),
        ])));
    }

    public function store(Request $request)
    {
        $installation = Installation::create($this->validated($request));
        $key = $installation->issueApiKey();
        $secret = $installation->issueWebhookSecret();
        $this->log($installation, 'Installation created; API key and webhook secret issued');

        return redirect()->route('installations.show', $installation)
            ->with('issued', ['api_key' => $key, 'webhook_secret' => $secret]);
    }

    public function show(Installation $installation)
    {
        $installation->load(['client', 'branch', 'product', 'credentials', 'backupTargets']);
        $deliveries = $installation->deliveries()->with('ticket')->limit(50)->get();

        return view('installations.show', compact('installation', 'deliveries'));
    }

    public function edit(Installation $installation)
    {
        return view('installations.form', $this->formData($installation));
    }

    public function update(Request $request, Installation $installation)
    {
        $wasRetired = $installation->status === 'retired';
        $installation->update($this->validated($request, $installation));
        $this->log($installation, 'Installation updated');

        if (! $wasRetired && $installation->status === 'retired') {
            // Nothing more is sent to a retired installation, so stop what is waiting for a retry.
            WebhookDelivery::where('installation_id', $installation->id)->where('status', 'pending')
                ->update(['status' => 'failed', 'next_attempt_at' => null, 'last_error' => 'Installation retired.']);
        }

        return redirect()->route('installations.show', $installation)->with('success', 'Installation updated.');
    }

    public function issueKey(Installation $installation)
    {
        $key = $installation->issueApiKey();
        $this->log($installation, 'API key replaced');

        return redirect()->route('installations.show', $installation)->with('issued', ['api_key' => $key]);
    }

    public function issueSecret(Installation $installation)
    {
        $secret = $installation->issueWebhookSecret();
        $this->log($installation, 'Webhook secret replaced');

        return redirect()->route('installations.show', $installation)->with('issued', ['webhook_secret' => $secret]);
    }

    public function ping(Installation $installation)
    {
        if ($installation->status === 'retired') {
            return redirect()->route('installations.show', $installation)->with('error', 'This installation is retired, so nothing is sent to it.');
        }

        $delivery = TicketWebhooks::ping($installation);

        return redirect()->route('installations.show', $installation)->with(
            $delivery->status === 'delivered' ? 'success' : 'error',
            $delivery->status === 'delivered'
                ? "Test delivered (HTTP {$delivery->last_response_code})."
                : 'Test failed: ' . rtrim($delivery->last_error ?? 'no response', '.') . ($delivery->status === 'pending' ? '. It will be retried.' : '.')
        );
    }

    public function retry(WebhookDelivery $delivery)
    {
        if ($delivery->status === 'delivered') {
            return back()->with('success', 'Already delivered; not sent again.');
        }

        // Not due yet, so webhooks:retry cannot send it a second time while this try runs.
        $delivery->forceFill(['status' => 'pending', 'next_attempt_at' => now()->addMinute()])->save();
        TicketWebhooks::attempt($delivery);
        $delivery->refresh();

        return back()->with($delivery->status === 'delivered' ? 'success' : 'error',
            $delivery->status === 'delivered' ? 'Delivered.' : 'Still failing: ' . $delivery->last_error);
    }

    private function validated(Request $request, ?Installation $installation = null): array
    {
        return $request->validate([
            'client_id' => 'required|exists:clients,id',
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('client_id', $request->input('client_id'))],
            'product_id' => 'nullable|exists:products,id',
            'name' => 'required|string|max:255',
            'instance_id' => ['required', 'string', 'max:100', Rule::unique('installations', 'instance_id')->ignore($installation?->id)],
            // Replies are sent here, so only HTTPS outside local testing, and only to public hosts.
            'webhook_url' => ['bail', 'nullable', 'url:https' . (app()->environment('local', 'testing') ? ',http' : ''), 'max:255', function ($attribute, $value, $fail) {
                if (! TicketWebhooks::allowsUrl($value)) {
                    $fail('The webhook URL must point to a public address, not localhost or a private network.');
                }
            }],
            'status' => 'required|in:active,retired',
            'notes' => 'nullable|string|max:5000',
            // Server profile. No passwords here: those go in the credential vault.
            'environment' => 'nullable|in:production,test,training',
            'hosting' => 'nullable|in:on_premise,cloud,other',
            'server_name' => 'nullable|string|max:255',
            'operating_system' => 'nullable|string|max:255',
            'cpu' => 'nullable|string|max:255',
            'ram_gb' => 'nullable|integer|min:0|max:100000',
            'disk_gb' => 'nullable|integer|min:0|max:10000000',
            'app_version' => 'nullable|string|max:100',
            'database_engine' => 'nullable|string|max:255',
            'tailscale_name' => 'nullable|string|max:255',
            'tunnel_hostname' => 'nullable|string|max:255',
            'technical_notes' => 'nullable|string|max:10000',
        ]);
    }

    private function formData(Installation $installation): array
    {
        return [
            'installation' => $installation,
            'clients' => Client::orderBy('name')->get(['id', 'name']),
            'branches' => Branch::orderBy('name')->get(['id', 'name', 'client_id']),
            'products' => Product::orderBy('name')->get(['id', 'name']),
        ];
    }

    private function log(Installation $installation, string $message): void
    {
        activity('installations')->causedBy(auth()->user())->performedOn($installation)
            ->withProperties(['instance_id' => $installation->instance_id, 'client_id' => $installation->client_id])
            ->log($message);
    }
}
