<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BackupTarget;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Lets an installation report its own backup results, as an alternative to manual updates.
class BackupApiController extends Controller
{
    public function store(Request $request)
    {
        $installation = $request->attributes->get('installation');
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'type' => ['nullable', Rule::in(array_keys(config('backups.types')))],
            'status' => ['required', Rule::in(array_keys(config('backups.statuses')))],
            'last_success_at' => 'nullable|date|before_or_equal:now',
            'note' => 'nullable|string|max:2000',
        ]);

        // The first report for a name creates the backup record; staff can fill in the rest. Two
        // first reports at once: the unique index stops the second insert, and firstOrCreate
        // (through createOrFirst) then returns the record the other one made.
        $target = BackupTarget::firstOrCreate(
            ['installation_id' => $installation->id, 'name' => $data['name']],
            ['client_id' => $installation->client_id, 'branch_id' => $installation->branch_id, 'type' => $data['type'] ?? 'other', 'expected_every_hours' => 24]
        );

        $target->record($data['status'], isset($data['last_success_at']) ? new \DateTime($data['last_success_at']) : null, $data['note'] ?? null, 'api', null);

        return response()->json([
            'name' => $target->name,
            'status' => $target->status,
            'health' => $target->health(),
            'last_success_at' => $target->last_success_at?->toIso8601String(),
        ], $target->wasRecentlyCreated ? 201 : 200);
    }
}
