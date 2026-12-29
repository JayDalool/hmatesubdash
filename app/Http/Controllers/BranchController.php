<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Client;
use App\Models\SubscriptionPlan;
use App\Support\ListPage;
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

    public function index(Request $request, Client $client)
    {
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $canDatabase = $request->user()->can('credentials.view');

        // The licenses the columns need, loaded up front so the number of queries does not grow
        // with the number of branches.
        $query = $client->branches()->with(['subscriptions.plan:id,name', 'subscriptions.product:id,name']);

        if ($search !== '') {
            $query->where(function ($q) use ($search, $canDatabase) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('location', 'like', "%{$search}%");

                // Searching by database would reveal its details to users who cannot see them.
                if ($canDatabase) {
                    $q->orWhere('db_host', 'like', "%{$search}%")
                      ->orWhere('db_name', 'like', "%{$search}%");
                }
            });
        }

        // The license each row shows is the branch's primary one, as on the branch page.
        $rows = $query->get()->map(fn (Branch $branch) => ['branch' => $branch, 'license' => $branch->primarySubscription()]);

        $columns = ['name' => 'asc', 'ends' => 'asc'];
        [$sort, $dir] = ListPage::sort($request, $columns, 'name');
        $key = match ($sort) {
            'name' => fn ($row) => mb_strtolower($row['branch']->name),
            'ends' => fn ($row) => $row['license']?->end_date?->toDateString(),
        };

        $branches = ListPage::paginate(
            ListPage::sortRows($rows, $key, $dir, fn ($row) => [mb_strtolower($row['branch']->name), $row['branch']->id]),
            $request
        );

        return view('branches.index', [
            'client' => $client,
            'branches' => $branches,
            'search' => $search,
            'sorting' => ['column' => $sort, 'dir' => $dir, 'columns' => $columns],
            'canDatabase' => $canDatabase,
        ]);
    }

    public function create(Client $client)
    {
        $client->refresh();

        return view('branches.create', compact('client'));
    }

    public function store(Client $client, Request $request)
    {
        $data = $request->validate([
            // max:255: the columns are varchar(255); longer text fails to save on MySQL.
            'name' => 'required|string|max:255',
            'location' => 'nullable|string|max:255',
            'db_name' => 'nullable|string|max:255',
            'db_host' => 'nullable|string|max:255',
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
            'location' => 'nullable|string|max:255',
            'db_host' => 'nullable|string|max:255',
            'db_port' => 'nullable|string|max:255',
            'db_name' => 'nullable|string|max:255',
            'db_username' => 'nullable|string|max:255',
            // A text column (it holds the encrypted password), so no 255 limit.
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
