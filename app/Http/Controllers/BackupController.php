<?php

namespace App\Http\Controllers;

use App\Models\BackupFollowup;
use App\Models\BackupTarget;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Installation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BackupController extends Controller
{
    public function index(Request $request)
    {
        $show = $request->query('show', 'all');
        $all = BackupTarget::with(['client', 'branch', 'installation'])->withCount('openFollowups')->orderBy('client_id')->orderBy('name')->get();

        $coverage = [
            'targets' => $all->count(),
            'ok' => $all->filter(fn ($t) => $t->health() === 'ok')->count(),
            'at_risk' => $all->filter->atRisk()->count(),
            'clients_without' => Client::whereDoesntHave('backupTargets')->count(),
            'overdue_followups' => BackupFollowup::whereNull('resolved_at')->whereDate('due_date', '<', today())->count(),
        ];

        $targets = $show === 'at_risk' ? $all->filter->atRisk()->values() : $all;

        return view('backups.index', compact('targets', 'coverage', 'show'));
    }

    public function create(Request $request)
    {
        return view('backups.form', $this->formData(new BackupTarget([
            'client_id' => $request->integer('client_id') ?: null,
            'installation_id' => $request->integer('installation_id') ?: null,
            'type' => 'local',
            'expected_every_hours' => 24,
        ])));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $target = BackupTarget::create(collect($data)->except('status')->all());
        $target->record($data['status'], null, 'Backup added', 'manual', $request->user());
        $this->log($target, 'Backup added');

        return redirect()->route('backups.show', $target)->with('success', 'Backup added.');
    }

    public function show(BackupTarget $backup)
    {
        $backup->load(['client', 'branch', 'installation', 'checks.user', 'followups.assignee']);

        return view('backups.show', ['target' => $backup, 'staff' => $this->staff()]);
    }

    public function edit(BackupTarget $backup)
    {
        return view('backups.form', $this->formData($backup));
    }

    public function update(Request $request, BackupTarget $backup)
    {
        $data = $this->validated($request, $backup);
        $backup->update($data);
        $this->log($backup, 'Backup details changed');

        return redirect()->route('backups.show', $backup)->with('success', 'Backup updated.');
    }

    public function record(Request $request, BackupTarget $backup)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(config('backups.statuses')))],
            'last_success_at' => 'nullable|date|before_or_equal:now',
            'note' => 'nullable|string|max:2000',
        ]);

        $backup->record($data['status'], isset($data['last_success_at']) ? new \DateTime($data['last_success_at']) : null, $data['note'] ?? null, 'manual', $request->user());
        $this->log($backup, 'Backup result recorded: ' . config("backups.statuses.{$data['status']}"));

        return redirect()->route('backups.show', $backup)->with('success', 'Result recorded.');
    }

    public function storeFollowup(Request $request, BackupTarget $backup)
    {
        $data = $request->validate([
            'action' => 'required|string|max:255',
            'assigned_user_id' => ['nullable', Rule::in($this->staff()->pluck('id')->all())],
            'due_date' => 'nullable|date',
        ]);

        $backup->followups()->create($data + ['created_by_user_id' => $request->user()->id]);
        $this->log($backup, 'Follow-up added: ' . $data['action']);

        return redirect()->route('backups.show', $backup)->with('success', 'Follow-up added.');
    }

    public function resolveFollowup(Request $request, BackupFollowup $followup)
    {
        $data = $request->validate(['resolution_note' => 'required|string|max:2000']);
        $followup->update($data + ['resolved_at' => now()]);
        $this->log($followup->target, 'Follow-up resolved: ' . $followup->action);

        return redirect()->route('backups.show', $followup->backup_target_id)->with('success', 'Follow-up resolved.');
    }

    private function validated(Request $request, ?BackupTarget $editing = null): array
    {
        return $request->validate([
            'client_id' => 'required|exists:clients,id',
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('client_id', $request->input('client_id'))],
            'installation_id' => ['nullable', Rule::exists('installations', 'id')->where('client_id', $request->input('client_id'))],
            // Installations report backups by name, so a name is used once per installation.
            'name' => ['required', 'string', 'max:255', Rule::when($request->filled('installation_id'), [
                Rule::unique('backup_targets')->where('installation_id', $request->input('installation_id'))->ignore($editing?->id),
            ])],
            'type' => ['required', Rule::in(array_keys(config('backups.types')))],
            'schedule' => 'nullable|string|max:255',
            'expected_every_hours' => 'required|integer|min:1|max:8760',
            'location' => 'nullable|string|max:255',
            'capacity_gb' => 'nullable|integer|min:0|max:4294967295', // unsigned int column
            'configuration' => 'nullable|string|max:5000',
            'notes' => 'nullable|string|max:5000',
            'status' => [$editing ? 'exclude' : 'required', Rule::in(array_keys(config('backups.statuses')))],
        ], ['name.unique' => 'This installation already has a backup with this name.']);
    }

    private function formData(BackupTarget $target): array
    {
        return [
            'target' => $target,
            'clients' => Client::orderBy('name')->get(['id', 'name']),
            'branches' => Branch::orderBy('name')->get(['id', 'name', 'client_id']),
            'installations' => Installation::orderBy('name')->get(['id', 'name', 'client_id']),
        ];
    }

    private function staff()
    {
        return User::orderBy('name')->get()->filter(fn (User $u) => $u->hasPermission('backups.edit'))->values();
    }

    private function log(BackupTarget $target, string $message): void
    {
        activity('backups')->causedBy(auth()->user())->performedOn($target)
            ->withProperties(['name' => $target->name, 'client_id' => $target->client_id])
            ->log($message);
    }
}
