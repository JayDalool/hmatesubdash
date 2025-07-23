<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Client;
use Illuminate\Http\Request;

class BranchController extends Controller
{


    public function index(Client $client)
    {
        $branches = $client->branches()->latest()->get();
        return view('branches.index', compact('client', 'branches'));
    }

    public function create(Client $client)
    {
        return view('branches.create', compact('client'));
    }

    public function store(Request $request, Client $client)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'price' => 'required|numeric',
            'subscription_start_date' => 'required|date',
            'subscription_end_date' => 'nullable|date|after_or_equal:subscription_start_date',
            'db_name' => 'required|string',
            'db_host' => 'required|string',
        ]);

        $client->branches()->create($data);

        return redirect()->route('branches.index', $client)
            ->with('success', 'Branch created successfully.');
    }
    public function show(Client $client, Branch $branch)
    {
        $branch->load('contacts'); // eager load
        return view('branches.show', compact('client', 'branch'));
    }


    public function edit(Client $client, Branch $branch)
    {
        return view('branches.edit', compact('client', 'branch'));
    }

    public function update(Request $request, Client $client, Branch $branch)
    {
        $branch->update($request->validate([
            'name' => 'required',
            'location' => 'nullable|string',
            'subscription_start_date' => 'required|date',
            'subscription_end_date' => 'nullable|date',
            'price_per_month' => 'required|numeric',
            'db_host' => 'nullable|string',
        ]));

        return redirect()->route('branches.index', $client)->with('success', 'Branch updated.');
    }

    public function destroy(Client $client, Branch $branch)
    {
        $branch->delete();
        return back()->with('success', 'Branch deleted.');
    }
}
