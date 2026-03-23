<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ClientProductSubscriptionController extends Controller
{
    public function index()
    {
        $subscriptions = ClientProductSubscription::with(['client', 'product'])
            ->latest()
            ->get();

        foreach ($subscriptions as $subscription) {
            $subscription->status = $this->calculateStatus($subscription);
        }

        return view('licenses.index', compact('subscriptions'));
    }

    public function create()
    {
        $clients = Client::orderBy('name')->get();
        $products = Product::where('is_active', true)->orderBy('name')->get();

        return view('licenses.create', compact('clients', 'products'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'client_id' => ['required', 'exists:clients,id'],
            'product_id' => ['required', 'exists:products,id'],
            'license_key' => ['nullable', 'string', 'max:255'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'price' => ['nullable', 'numeric'],
            'notes' => ['nullable', 'string'],
        ]);

        $exists = ClientProductSubscription::where('client_id', $validated['client_id'])
            ->where('product_id', $validated['product_id'])
            ->exists();

        if ($exists) {
            return back()
                ->withErrors(['product_id' => 'This client already has this product assigned.'])
                ->withInput();
        }

        $validated['status'] = $this->determineStatus(
            $validated['start_date'] ?? null,
            $validated['end_date'] ?? null
        );

        ClientProductSubscription::create($validated);

        return redirect()
            ->to(route('clients.show', $validated['client_id']) . '?tab=product-licenses')
            ->with('success', 'License created successfully.');
    }

    public function edit(ClientProductSubscription $license)
    {
        $clients = Client::orderBy('name')->get();
        $products = Product::where('is_active', true)->orderBy('name')->get();

        return view('licenses.edit', compact('license', 'clients', 'products'));
    }

    public function update(Request $request, ClientProductSubscription $license)
    {
        $validated = $request->validate([
            'client_id' => ['required', 'exists:clients,id'],
            'product_id' => ['required', 'exists:products,id'],
            'license_key' => ['nullable', 'string', 'max:255'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'price' => ['nullable', 'numeric'],
            'notes' => ['nullable', 'string'],
            'status' => ['nullable', 'in:active,expiring,expired,suspended'],
        ]);

        $duplicate = ClientProductSubscription::where('client_id', $validated['client_id'])
            ->where('product_id', $validated['product_id'])
            ->where('id', '!=', $license->id)
            ->exists();

        if ($duplicate) {
            return back()
                ->withErrors(['product_id' => 'This client already has this product assigned.'])
                ->withInput();
        }

        $validated['status'] = $validated['status'] ?? $this->determineStatus(
            $validated['start_date'] ?? null,
            $validated['end_date'] ?? null
        );

        $license->update($validated);

        return redirect()
            ->to(route('clients.show', $license->client_id) . '?tab=product-licenses')
            ->with('success', 'License updated successfully.');
    }

    public function destroy(ClientProductSubscription $license)
    {
        $clientId = $license->client_id;

        $license->delete();

        return redirect()
            ->to(route('clients.show', $clientId) . '?tab=product-licenses')
            ->with('success', 'License deleted successfully.');
    }

    private function determineStatus($startDate, $endDate): string
    {
        $now = Carbon::now();

        if (!$endDate) {
            return 'expired';
        }

        $end = Carbon::parse($endDate);

        if ($end->lt($now)) {
            return 'expired';
        }

        if ($now->diffInMonths($end) <= 3) {
            return 'expiring';
        }

        return 'active';
    }

    private function calculateStatus(ClientProductSubscription $subscription): string
    {
        if ($subscription->status === 'suspended') {
            return 'suspended';
        }

        return $this->determineStatus($subscription->start_date, $subscription->end_date);
    }
}
