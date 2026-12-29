<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\ClientProductSubscriptionLog;
use App\Models\Product;
use App\Models\SubscriptionPlan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class ClientProductSubscriptionController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->input('q');

        $subscriptions = ClientProductSubscription::with(['client', 'branch', 'product', 'plan'])
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('license_key', 'like', "%{$search}%")
                        ->orWhereHas('client', function ($clientQuery) use ($search) {
                            $clientQuery->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('product', function ($productQuery) use ($search) {
                            $productQuery->where('name', 'like', "%{$search}%");
                        });
                });
            })
            ->latest()
            ->get();

        return view('licenses.index', compact('subscriptions', 'search'));
    }

    public function create()
    {
        $clients = Client::orderBy('name')->get();
        $products = Product::where('is_active', true)->orderBy('name')->get();

        [$branches, $plans] = $this->branchesAndPlans();

        return view('licenses.create', compact('clients', 'products', 'branches', 'plans'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'client_id' => ['required', 'exists:clients,id'],
            'product_id' => ['required', 'exists:products,id'],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('client_id', $request->input('client_id'))],
            'subscription_plan_id' => ['nullable', Rule::exists('subscription_plans', 'id')->where('product_id', $request->input('product_id'))],
            'term' => ['required', Rule::in(['monthly', 'annual'])],
            'license_key' => ['nullable', 'string', 'max:255'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
        ]);

        $validated['status'] = $this->determineStatus(
            $validated['end_date'] ?? null,
            null,
            $validated['term']
        );

        $license = ClientProductSubscription::create($validated);

        $summary = $this->buildCreateSummary($license);

        $this->logLicenseEvent(
            $license,
            'created',
            null,
            $license->only([
                'client_id',
                'product_id',
                'term',
                'license_key',
                'start_date',
                'end_date',
                'status',
                'price',
                'notes',
            ]),
            $summary
        );

        return redirect()
            ->to(route('clients.show', $validated['client_id']) . '?tab=product-licenses')
            ->with('success', 'License created successfully.');
    }

    public function edit(ClientProductSubscription $license)
    {
        $clients = Client::orderBy('name')->get();
        $products = Product::where('is_active', true)->orderBy('name')->get();

        [$branches, $plans] = $this->branchesAndPlans();

        return view('licenses.edit', compact('license', 'clients', 'products', 'branches', 'plans'));
    }

    public function update(Request $request, ClientProductSubscription $license)
    {
        $validated = $request->validate([
            'client_id' => ['required', 'exists:clients,id'],
            'product_id' => ['required', 'exists:products,id'],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('client_id', $request->input('client_id'))],
            'subscription_plan_id' => ['nullable', Rule::exists('subscription_plans', 'id')->where('product_id', $request->input('product_id'))],
            'license_key' => ['nullable', 'string', 'max:255'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
            'status' => ['nullable', 'in:active,expiring,expired,suspended,cancelled,terminated'],
            'term' => ['nullable', Rule::in(['monthly', 'annual'])],
        ]);

        // The term is corrected here like the price and dates; nothing else changes it. Left empty
        // (a license added before the term was asked for), it stays as it is.
        if (($validated['term'] ?? null) === null) {
            unset($validated['term']);
        }

        $oldValues = $license->only([
            'client_id',
            'branch_id',
            'product_id',
            'subscription_plan_id',
            'term',
            'license_key',
            'start_date',
            'end_date',
            'status',
            'price',
            'notes',
        ]);

        $validated['status'] = $this->determineStatus(
            $validated['end_date'] ?? null,
            $validated['status'] ?? null,
            $validated['term'] ?? $license->term
        );

        $license->update($validated);
        $license->refresh();

        $newValues = $license->only([
            'client_id',
            'branch_id',
            'product_id',
            'subscription_plan_id',
            'term',
            'license_key',
            'start_date',
            'end_date',
            'status',
            'price',
            'notes',
        ]);

        $summary = $this->buildEditSummary($oldValues, $newValues);

        $this->logLicenseEvent(
            $license,
            'edited',
            $oldValues,
            $newValues,
            $summary
        );

        return redirect()
            ->to(route('clients.show', $license->client_id) . '?tab=product-licenses')
            ->with('success', 'License updated successfully.');
    }

    public function destroy(ClientProductSubscription $license)
    {
        $clientId = $license->client_id;

        $oldValues = $license->only([
            'client_id',
            'branch_id',
            'product_id',
            'term',
            'subscription_plan_id',
            'license_key',
            'start_date',
            'end_date',
            'status',
            'price',
            'notes',
        ]);

        $summary = 'License deleted';

        $this->logLicenseEvent(
            $license,
            'deleted',
            $oldValues,
            null,
            $summary
        );

        $license->delete();

        return redirect()
            ->to(route('clients.show', $clientId) . '?tab=product-licenses')
            ->with('success', 'License deleted successfully.');
    }

    private function branchesAndPlans(): array
    {
        return [
            Branch::with('client')->orderBy('client_id')->orderBy('name')->get(),
            SubscriptionPlan::with('product')->orderBy('name')->get(),
        ];
    }

    // The expiring window follows the term; a license from before terms were asked for has none and
    // gets the default window.
    private function determineStatus($endDate, ?string $currentStatus = null, ?string $term = null): string
    {
        if (in_array($currentStatus, ClientProductSubscription::MANUAL_STATUSES, true)) {
            return $currentStatus;
        }

        return ClientProductSubscription::dateStatus($endDate ? Carbon::parse($endDate) : null, $term);
    }

    private function logLicenseEvent(
        ?ClientProductSubscription $license,
        string $action,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $note = null
    ): void {
        ClientProductSubscriptionLog::create([
            'client_product_subscription_id' => $license?->id,
            'client_id' => $license?->client_id,
            'product_id' => $license?->product_id,
            'changed_by_user_id' => Auth::id(),
            'action' => $action,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'note' => $note,
        ]);
    }

    private function buildCreateSummary(ClientProductSubscription $license): string
    {
        $parts = [];

        if ($license->term) {
            $parts[] = 'Term set to ' . $license->term;
        }

        if ($license->price !== null) {
            $parts[] = 'Price set to $' . number_format((float) $license->price, 2);
        }

        if ($license->start_date) {
            $parts[] = 'Start date set to ' . $license->start_date->format('Y-m-d');
        }

        if ($license->end_date) {
            $parts[] = 'End date set to ' . $license->end_date->format('Y-m-d');
        }

        if ($license->license_key) {
            $parts[] = 'License key added';
        }

        return $parts
            ? 'License created. ' . implode('. ', $parts) . '.'
            : 'License created.';
    }

    private function buildEditSummary(array $oldValues, array $newValues): string
    {
        $changes = [];

        if (($oldValues['price'] ?? null) != ($newValues['price'] ?? null)) {
            $changes[] = 'Price changed from $' . number_format((float) ($oldValues['price'] ?? 0), 2)
                . ' to $' . number_format((float) ($newValues['price'] ?? 0), 2);
        }

        if (($oldValues['start_date'] ?? null) != ($newValues['start_date'] ?? null)) {
            $changes[] = 'Start date changed from '
                . $this->formatDateValue($oldValues['start_date'] ?? null)
                . ' to ' . $this->formatDateValue($newValues['start_date'] ?? null);
        }

        if (($oldValues['end_date'] ?? null) != ($newValues['end_date'] ?? null)) {
            $changes[] = 'End date changed from '
                . $this->formatDateValue($oldValues['end_date'] ?? null)
                . ' to ' . $this->formatDateValue($newValues['end_date'] ?? null);
        }

        if (($oldValues['term'] ?? null) != ($newValues['term'] ?? null)) {
            $changes[] = ($oldValues['term'] ?? null)
                ? "Term changed from {$oldValues['term']} to {$newValues['term']}"
                : "Term set to {$newValues['term']}";
        }

        if (($oldValues['license_key'] ?? null) != ($newValues['license_key'] ?? null)) {
            $changes[] = 'License key updated';
        }

        if (($oldValues['status'] ?? null) != ($newValues['status'] ?? null)) {
            $changes[] = 'Status changed from '
                . ($oldValues['status'] ?? 'none')
                . ' to ' . ($newValues['status'] ?? 'none');
        }

        if (($oldValues['notes'] ?? null) != ($newValues['notes'] ?? null)) {
            $changes[] = 'Notes updated';
        }

        if (($oldValues['product_id'] ?? null) != ($newValues['product_id'] ?? null)) {
            $changes[] = 'Product assignment changed';
        }

        if (($oldValues['client_id'] ?? null) != ($newValues['client_id'] ?? null)) {
            $changes[] = 'Client assignment changed';
        }

        return $changes
            ? implode('. ', $changes) . '.'
            : 'License edited with no visible field changes.';
    }

    private function formatDateValue($value): string
    {
        if (empty($value)) {
            return 'none';
        }

        return Carbon::parse($value)->format('Y-m-d');
    }
}
