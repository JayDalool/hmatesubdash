<?php

namespace App\Http\Controllers;

use App\Models\BackupFollowup;
use App\Models\BackupTarget;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Installation;
use App\Models\User;
use App\Support\ListPage;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class BackupController extends Controller
{
    public function index(Request $request)
    {
        // The list used ?show=at_risk for Need attention; links already sent in the daily email
        // and bookmarks land on the view.
        if ($request->has('show')) {
            return redirect()->route('backups.index', array_filter(
                ['view' => $request->query('show') === 'at_risk' ? 'at_risk' : null] + Arr::except($request->query(), 'show'),
                fn ($value) => $value !== null && $value !== ''
            ));
        }

        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $types = config('backups.types');
        $type = is_string($request->query('type')) && array_key_exists($request->query('type'), $types) ? $request->query('type') : null;

        // Health is worked out from the last result and the expected interval (BackupTarget::health),
        // so the views, the sort and the pages are worked out here over every backup. The coverage
        // line is for all backups, whatever the search and filters.
        $all = BackupTarget::with(['client:id,name', 'branch:id,name'])->withCount('openFollowups')->get();
        $coverage = [
            'targets' => $all->count(),
            'at_risk' => $all->filter->atRisk()->count(),
            'clients_without' => Client::whereDoesntHave('backupTargets')->count(),
            'overdue_followups' => BackupFollowup::whereNull('resolved_at')->whereDate('due_date', '<', today())->count(),
        ];

        $needle = mb_strtolower($search);
        $matching = $all->filter(fn (BackupTarget $t) => ($type === null || $t->type === $type)
            && ($needle === '' || str_contains(mb_strtolower($t->name . "\n" . $t->client?->name), $needle)));

        $views = [
            'all' => ['All', $matching->count(), null],
            'ok' => ['OK', $matching->filter(fn ($t) => $t->health() === 'ok')->count(), null],
            'at_risk' => ['Need attention', $matching->filter->atRisk()->count(), 'warning'],
        ];
        $view = ListPage::view($request, $views);

        $columns = ['name' => 'asc', 'client' => 'asc', 'success' => 'asc', 'followups' => 'desc'];
        [$sort, $dir] = ListPage::sort($request, $columns, 'client');
        $clientName = fn (BackupTarget $t) => mb_strtolower($t->client?->name ?? '');
        $key = match ($sort) {
            'name' => fn ($t) => mb_strtolower($t->name),
            'client' => fn ($t) => [$clientName($t), mb_strtolower($t->name)],
            // Never succeeded goes last either way.
            'success' => fn ($t) => $t->last_success_at?->format('Y-m-d H:i:s'),
            'followups' => fn ($t) => (int) $t->open_followups_count,
        };

        $shown = match ($view) {
            'ok' => $matching->filter(fn ($t) => $t->health() === 'ok'),
            'at_risk' => $matching->filter->atRisk(),
            default => $matching,
        };
        $targets = ListPage::paginate(ListPage::sortRows($shown, $key, $dir, fn ($t) => [$clientName($t), $t->id]), $request);

        return view('backups.index', [
            'targets' => $targets,
            'coverage' => $coverage,
            'search' => $search,
            'views' => $views,
            'view' => $view,
            'sorting' => ['column' => $sort, 'dir' => $dir, 'columns' => $columns],
            'types' => $types,
            'type' => $type,
        ]);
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
            // integer: exists alone accepts a list of ids (branch_id[]=1), which cannot be saved.
            'client_id' => 'required|integer|exists:clients,id',
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('client_id', $request->input('client_id'))],
            'installation_id' => ['nullable', 'integer', Rule::exists('installations', 'id')->where('client_id', $request->input('client_id'))],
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
        ], ['name.unique' => 'This installation already has a backup with this name.'], [
            // As the backup form names them: "The client field is required."
            'client_id' => 'client',
            'branch_id' => 'branch',
            'installation_id' => 'installation',
            'expected_every_hours' => 'expected interval',
            'location' => 'storage location',
            'capacity_gb' => 'capacity (GB)',
            'status' => 'current status',
        ]);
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
