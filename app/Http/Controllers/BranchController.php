<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Client;
use App\Models\SubscriptionPlan;
use Illuminate\Http\Request;

class BranchController extends Controller
{
    // "The database host field …" rather than "The db host field …" in the form's messages.
    private const ATTRIBUTES = [
        'db_host' => 'database host',
        'db_port' => 'database port',
        'db_name' => 'database name',
        'db_username' => 'database username',
        'db_password' => 'database password',
    ];

    public function index(Client $client)
    {
        $branches = $client->branches()->latest()->get();

        return view('branches.index', compact('client', 'branches'));
    }

    public function create(Client $client)
    {
        $client->refresh();

        return view('branches.create', compact('client'));
    }

    public function store(Client $client, Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string',
            'location' => 'nullable|string',
            'db_name' => 'nullable|string',
            'db_host' => 'nullable|string',
        ], [], self::ATTRIBUTES);

        // The branch's subscription is set afterwards on its Subscription tab.
        $client->branches()->create($this->withoutCredentialsUnlessAllowed([
            'name' => $data['name'],
            'location' => $data['location'] ?? null,
            'db_name' => $data['db_name'] ?? null,
            'db_host' => $data['db_host'] ?? null,
        ]));

        return redirect()->route('clients.show', [$client, 'tab' => 'branches'])
            ->with('success', 'Branch created successfully.');
    }

    public function show(Client $client, Branch $branch)
    {
        abort_unless($branch->client_id === $client->id, 404);

        $branch->refresh()->load(['subscriptions.plan', 'payments.contract:id,currency']);
        $plans = SubscriptionPlan::with('product')->get();

        return view('branches.show', compact('client', 'branch', 'plans'));
    }

    public function edit(Client $client, Branch $branch)
    {
        abort_unless($branch->client_id === $client->id, 404);

        return view('branches.edit', compact('client', 'branch'));
    }

    public function update(Request $request, Client $client, Branch $branch)
    {
        abort_unless($branch->client_id === $client->id, 404);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'location' => 'nullable|string',
            'db_host' => 'nullable|string',
            'db_port' => 'nullable|string',
            'db_name' => 'nullable|string',
            'db_username' => 'nullable|string',
            'db_password' => 'nullable|string',
        ], [], self::ATTRIBUTES);

        $branch->update($this->withoutCredentialsUnlessAllowed($data));

        return redirect()->route('branches.index', $client)->with('success', 'Branch updated.');
    }

    public function destroy(Client $client, Branch $branch)
    {
        abort_unless($branch->client_id === $client->id, 404);

        // The database would delete its payments with it (cascade), leaving their invoice scans
        // behind. Payments have their own delete rules; the branch goes only once they are gone.
        $payments = $branch->payments()->count();
        if ($payments) {
            return back()->with('error', "{$branch->name} has {$payments} " . \Illuminate\Support\Str::plural('payment', $payments) . '. They would be deleted with the branch, so it cannot be deleted while they exist.');
        }

        $branch->delete();

        return back()->with('success', 'Branch deleted.');
    }
}
