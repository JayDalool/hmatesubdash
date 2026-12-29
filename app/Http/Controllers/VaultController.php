<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Installation;
use App\Models\VaultCredential;
use App\Support\ListPage;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Stored passwords and keys. Lists never show secrets; reading one needs vault.reveal, a recent
// password confirmation, and is logged with who, when and from where.
class VaultController extends Controller
{
    public function index(Request $request)
    {
        $query = fn (string $name) => is_string($request->query($name)) ? trim($request->query($name)) : '';
        $search = $query('q');
        $kind = array_key_exists($query('kind'), VaultCredential::KINDS) ? $query('kind') : null;
        // Saving, changing or deleting a credential comes back here with ?client_id=, as do links
        // that ask for one client. The filter then shows which client the list is for, offering
        // the clients that have credentials and the one asked for.
        $clients = Client::whereIn('id', VaultCredential::select('client_id'))
            ->when(ctype_digit($query('client_id')), fn ($q) => $q->orWhere('id', (int) $query('client_id')))
            ->orderBy('name')->pluck('name', 'id');
        $client = $clients->has($query('client_id')) ? (int) $query('client_id') : null;

        $columns = ['label' => 'asc', 'client' => 'asc', 'changed' => 'desc'];
        [$sort, $dir] = ListPage::sort($request, $columns, 'client');

        // The secret is not even read: the list never shows it, and the search never looks at it.
        // $dir is asc or desc (ListPage::sort), never the request's own text.
        $credentials = ListPage::paginateQuery(VaultCredential::query()
            ->select(['id', 'client_id', 'branch_id', 'installation_id', 'label', 'kind', 'username', 'host', 'secret_changed_at'])
            ->with(['client:id,name', 'branch:id,name', 'installation:id,name'])
            ->when($client, fn ($q, $id) => $q->where('client_id', $id))
            ->when($kind, fn ($q, $v) => $q->where('kind', $v))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('label', 'like', "%{$search}%")
                ->orWhere('host', 'like', "%{$search}%")
                ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$search}%"))))
            ->when($sort === 'label', fn ($q) => $q->orderBy('label', $dir))
            ->when($sort === 'client', fn ($q) => $q->orderBy(Client::select('name')->whereColumn('clients.id', 'vault_credentials.client_id'), $dir)->orderBy('label'))
            // A credential without a date goes last either way.
            ->when($sort === 'changed', fn ($q) => $q->orderByRaw('secret_changed_at is null')->orderBy('secret_changed_at', $dir))
            ->orderBy('id'));

        return view('vault.index', [
            'credentials' => $credentials,
            'search' => $search,
            'sorting' => ['column' => $sort, 'dir' => $dir, 'columns' => $columns],
            'kind' => $kind,
            'clients' => $clients,
            'client' => $client,
        ]);
    }

    public function create(Request $request)
    {
        return view('vault.form', $this->formData(new VaultCredential([
            'client_id' => $request->integer('client_id') ?: null,
            'installation_id' => $request->integer('installation_id') ?: null,
            'kind' => 'server',
        ])));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, true);
        $credential = new VaultCredential($data);
        $credential->secret = $data['secret'];
        $credential->secret_changed_at = now();
        $credential->created_by_user_id = $request->user()->id;
        $credential->updated_by_user_id = $request->user()->id;
        $credential->save();

        $this->log($request, $credential, 'Credential created');

        return redirect()->route('vault.index', ['client_id' => $credential->client_id])->with('success', "Credential \"{$credential->label}\" saved.");
    }

    public function edit(VaultCredential $credential)
    {
        return view('vault.form', $this->formData($credential));
    }

    public function update(Request $request, VaultCredential $credential)
    {
        $data = $this->validated($request, false, $credential);
        $credential->fill($data);
        $secretChanged = filled($data['secret'] ?? null);
        if ($secretChanged) {
            $credential->secret = $data['secret'];
            $credential->secret_changed_at = now();
        }
        $credential->updated_by_user_id = $request->user()->id;
        $credential->save();

        $this->log($request, $credential, $secretChanged ? 'Credential changed (new secret)' : 'Credential details changed');

        return redirect()->route('vault.index', ['client_id' => $credential->client_id])->with('success', 'Credential updated.');
    }

    public function destroy(Request $request, VaultCredential $credential)
    {
        $this->log($request, $credential, 'Credential deleted');
        $credential->delete();

        return redirect()->route('vault.index', ['client_id' => $credential->client_id])->with('success', 'Credential deleted.');
    }

    public function reveal(Request $request, VaultCredential $credential)
    {
        $credential->forceFill(['last_revealed_at' => now()])->saveQuietly();
        $this->log($request, $credential, 'Credential revealed');

        return response()
            ->view('vault.reveal', ['credential' => $credential->load('client', 'branch', 'installation')])
            ->header('Cache-Control', 'no-store, private')
            ->header('Pragma', 'no-cache');
    }

    private function validated(Request $request, bool $creating, ?VaultCredential $credential = null): array
    {
        return $request->validate([
            // integer: exists alone accepts a list of ids (branch_id[]=1), which cannot be saved.
            'client_id' => 'required|integer|exists:clients,id',
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('client_id', $request->input('client_id'))],
            'installation_id' => ['nullable', 'integer', Rule::exists('installations', 'id')->where('client_id', $request->input('client_id'))],
            'label' => 'required|string|max:255',
            'kind' => ['required', Rule::in(array_keys(VaultCredential::KINDS))],
            'username' => 'nullable|string|max:255',
            'host' => 'nullable|string|max:255',
            'secret' => [$creating ? 'required' : 'nullable', 'string', 'max:5000'],
            'notes' => 'nullable|string|max:5000',
        ], [], [
            // As the credential form names them: "The client field is required."
            'client_id' => 'client',
            'branch_id' => 'branch',
            'installation_id' => 'installation',
            'host' => 'host / URL',
        ]);
    }

    private function formData(VaultCredential $credential): array
    {
        return [
            'credential' => $credential,
            'clients' => Client::orderBy('name')->get(['id', 'name']),
            'branches' => Branch::orderBy('name')->get(['id', 'name', 'client_id']),
            'installations' => Installation::orderBy('name')->get(['id', 'name', 'client_id']),
        ];
    }

    private function log(Request $request, VaultCredential $credential, string $message): void
    {
        activity('vault')
            ->causedBy($request->user())
            ->performedOn($credential)
            ->withProperties([
                'label' => $credential->label,
                'client_id' => $credential->client_id,
                'ip' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 200),
            ])
            ->log($message);
    }
}
