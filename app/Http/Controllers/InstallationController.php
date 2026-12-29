<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Installation;
use App\Models\Product;
use App\Models\WebhookDelivery;
use App\Services\TicketWebhooks;
use App\Support\ListPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class InstallationController extends Controller
{
    public function index(Request $request)
    {
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';

        // The installations matching the search; the views, the count line and the rows start here.
        $filtered = fn () => Installation::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('instance_id', 'like', "%{$search}%")
                ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$search}%"))));

        $counts = $filtered()->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status');
        $views = [
            'all' => ['All', (int) $counts->sum(), null],
            'active' => ['Active', (int) $counts->get('active', 0), null],
            'retired' => ['Retired', (int) $counts->get('retired', 0), null],
        ];
        $view = ListPage::view($request, $views);

        $columns = ['name' => 'asc', 'client' => 'asc', 'seen' => 'desc'];
        [$sort, $dir] = ListPage::sort($request, $columns, 'client');

        // $dir is asc or desc (ListPage::sort), never the request's own text.
        $installations = ListPage::paginateQuery($filtered()->with(['client:id,name', 'branch:id,name', 'product:id,name'])
            ->withCount(['deliveries as failed_deliveries_count' => fn ($q) => $q->where('status', 'failed')])
            ->when($view !== 'all', fn ($q) => $q->where('status', $view))
            ->when($sort === 'name', fn ($q) => $q->orderBy('name', $dir))
            ->when($sort === 'client', fn ($q) => $q->orderBy(Client::select('name')->whereColumn('clients.id', 'installations.client_id'), $dir)->orderBy('name'))
            // Never called goes last either way.
            ->when($sort === 'seen', fn ($q) => $q->orderByRaw('last_seen_at is null')->orderBy('last_seen_at', $dir))
            ->orderBy('id'));

        return view('installations.index', [
            'installations' => $installations,
            'search' => $search,
            'views' => $views,
            'view' => $view,
            'sorting' => ['column' => $sort, 'dir' => $dir, 'columns' => $columns],
            'failing' => $filtered()->whereHas('deliveries', fn ($q) => $q->where('status', 'failed'))->count(),
        ]);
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
        [$level, $message] = TicketWebhooks::retryByHand($delivery);

        return back()->with($level, $message);
    }

    private function validated(Request $request, ?Installation $installation = null): array
    {
        return $request->validate([
            // integer: exists alone accepts a list of ids (branch_id[]=1), which cannot be saved.
            'client_id' => 'required|integer|exists:clients,id',
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('client_id', $request->input('client_id'))],
            'product_id' => 'nullable|integer|exists:products,id',
            'name' => 'required|string|max:255',
            'instance_id' => ['required', 'string', 'max:100', Rule::unique('installations', 'instance_id')->ignore($installation?->id)],
            // Replies are sent here, so only HTTPS outside local testing, and only to public hosts.
            'webhook_url' => ['bail', 'nullable', 'url:https' . (app()->environment('local', 'testing') ? ',http' : ''), 'max:255', function ($attribute, $value, $fail) use ($installation) {
                // An unchanged URL was checked when it was saved, and every delivery checks it
                // again, so a tunnel host that is down for now does not block other changes.
                if ($installation?->webhook_url === $value) {
                    return;
                }
                if (! TicketWebhooks::allowsUrl($value)) {
                    $fail('The webhook URL must point to a host that resolves to a public address, not localhost or a private network.');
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
        ], [], [
            // As the installation form names them: "The client field is required."
            'client_id' => 'client',
            'branch_id' => 'branch',
            'product_id' => 'product',
            'instance_id' => 'installation id',
            'webhook_url' => 'webhook URL',
            'cpu' => 'CPU',
            'ram_gb' => 'RAM (GB)',
            'disk_gb' => 'disk (GB)',
            'app_version' => 'H-Mate version',
            'database_engine' => 'database',
            'tailscale_name' => 'Tailscale machine name',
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
