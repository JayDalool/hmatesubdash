<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Client;
use App\Models\Branch;

class DbCredentialController extends Controller
{
    public function updateClient(Request $request, Client $client)
    {
        $validated = $request->validate([
            'db_host' => 'required|string',
            'db_port' => 'required|string',
            'db_name' => 'required|string',
            'db_username' => 'required|string',
            'db_password' => 'nullable|string',
            'link' => 'nullable|url',
            'subscription_start_date' => 'nullable|date',
            'subscription_end_date' => 'nullable|date|after_or_equal:subscription_start_date',
        ]);

        $validated = $this->preserveExistingPassword($request, $validated, $client->db_password);

        $client->update($validated);

        return redirect()->route('clients.show', $client->id)
            ->with('success', 'Database credentials updated.')
            ->with('tab', 'db');
    }

    public function updateBranch(Request $request, Client $client, Branch $branch)
    {
        if ($branch->client_id !== $client->id) {
            abort(404);
        }

        $validated = $request->validate([
            'db_host' => 'required|string',
            'db_port' => 'required|string',
            'db_name' => 'required|string',
            'db_username' => 'required|string',
            'db_password' => 'nullable|string',
            'link' => 'nullable|url',
            'subscription_start_date' => 'nullable|date',
            'subscription_end_date' => 'nullable|date|after_or_equal:subscription_start_date',
        ]);

        $validated = $this->preserveExistingPassword($request, $validated, $branch->db_password);

        $branch->update($validated);

        return redirect()->route('branches.show', [
            'client' => $client->id,
            'branch' => $branch->id,
        ])->with('success', 'Database credentials updated.')
          ->with('tab', 'db');
    }

    protected function handleUpdate(Request $request, $model)
    {
        $validated = $request->validate([
            'db_host' => 'required|string',
            'db_port' => 'required|string',
            'db_name' => 'required|string',
            'db_username' => 'required|string',
            'db_password' => 'nullable|string',
            'link' => 'nullable|url',
            'subscription_start_date' => 'nullable|date',
            'subscription_end_date' => 'nullable|date|after_or_equal:subscription_start_date',
        ]);

        $validated = $this->preserveExistingPassword($request, $validated, $model->db_password ?? null);

        $model->update($validated);

        if ($model instanceof Client) {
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

    public function store(Request $request, Client $client)
    {
        $validated = $request->validate([
            'db_host' => 'required|string',
            'db_port' => 'required|string',
            'db_name' => 'required|string',
            'db_username' => 'required|string',
            'db_password' => 'nullable|string',
            'link' => 'nullable|url',
            'subscription_start_date' => 'nullable|date',
            'subscription_end_date' => 'nullable|date|after_or_equal:subscription_start_date',
        ]);

        $client->update($validated);

        return redirect()->route('clients.show', $client->id)
            ->with('success', 'DB credentials saved.')
            ->with('tab', 'db');
    }

    private function preserveExistingPassword(Request $request, array $validated, ?string $existingPassword): array
    {
        if ($request->filled('db_password')) {
            return $validated;
        }

        unset($validated['db_password']);

        if ($existingPassword !== null) {
            $validated['db_password'] = $existingPassword;
        }

        return $validated;
    }
}
