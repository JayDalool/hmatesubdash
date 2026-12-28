<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Installation;
use App\Models\VaultCredential;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Stored passwords and keys. Lists never show secrets; reading one needs vault.reveal, a recent
// password confirmation, and is logged with who, when and from where.
class VaultController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $credentials = VaultCredential::with(['client', 'branch', 'installation'])
            ->when($request->integer('client_id'), fn ($q, $id) => $q->where('client_id', $id))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('label', 'like', "%{$search}%")
                ->orWhere('host', 'like', "%{$search}%")
                ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$search}%"))))
            ->orderBy('client_id')->orderBy('label')
            ->paginate(50)->withQueryString();

        return view('vault.index', compact('credentials', 'search'));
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
            'client_id' => 'required|exists:clients,id',
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('client_id', $request->input('client_id'))],
            'installation_id' => ['nullable', Rule::exists('installations', 'id')->where('client_id', $request->input('client_id'))],
            'label' => 'required|string|max:255',
            'kind' => ['required', Rule::in(array_keys(VaultCredential::KINDS))],
            'username' => 'nullable|string|max:255',
            'host' => 'nullable|string|max:255',
            'secret' => [$creating ? 'required' : 'nullable', 'string', 'max:5000'],
            'notes' => 'nullable|string|max:5000',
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
