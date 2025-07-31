<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Client;
use App\Models\Branch;

class DbCredentialController extends Controller
{
    // ✅ Update Client
    public function updateClient(Request $request, Client $client)
    {
        $validated = $request->validate([
            'db_host'     => 'required|string',
            'db_port'     => 'required|numeric',
            'db_name'     => 'required|string',
            'db_username' => 'required|string',
            'db_password' => 'required|string',
            'link'        => 'nullable|url',
        ]);

        $client->update($validated);

        return redirect()->route('clients.show', $client->id)
            ->with('success', 'Database credentials updated.')
            ->with('tab', 'db');
    }


    // ✅ Update Branch
    // ✅ Update Branch
    public function updateBranch(Request $request, Client $client, Branch $branch)
    {
        $validated = $request->validate([
            'db_host'     => 'required|string',
            'db_port'     => 'required|string',
            'db_name'     => 'required|string',
            'db_username' => 'required|string',
            'db_password' => 'required|string',
            'link'        => 'nullable|url',
        ]);

        $branch->update($validated);

        return redirect()->route('branches.show', [
            'client' => $client->id,
            'branch' => $branch->id,
        ])->with('success', 'Database credentials updated.')->with('tab', 'db');
    }

    // ✅ Shared method
    protected function handleUpdate(Request $request, $model)
    {
        $validated = $request->validate([
            'db_host'     => 'required|string',
            'db_port'     => 'required|numeric',
            'db_name'     => 'required|string',
            'db_username' => 'required|string',
            'db_password' => 'required|string',
            'link'        => 'nullable|url',
        ]);

        $model->update($validated);

        if ($model instanceof \App\Models\Client) {
            return redirect()->route('clients.show', $model->id)
                ->with('success', 'Database credentials updated.')
                ->with('tab', 'db');
        }

        return redirect()->route('branches.show', [
            'client' => $model->client_id,
            'branch' => $model->id,
        ])->with('success', 'Database credentials updated.')
        ->with('tab', 'db');
    }


    // ✅ Store for both Client and Branch
    public function store(Request $request, Client $client)
    {
        $validated = $request->validate([
            'db_host'     => 'required|string',
            'db_port'     => 'required|string',
            'db_name'     => 'required|string',
            'db_username' => 'required|string',
            'db_password' => 'nullable|string',
            'link'        => 'nullable|url',
        ]);

        $client->update($validated);

        return redirect()->route('clients.show', $client->id)
            ->with('success', 'DB credentials saved.')
            ->with('tab', 'db');
    }


}
