<x-page eyebrow="Technical" title="Credential vault" subtitle="Passwords and keys are encrypted and never shown in lists. Revealing one asks for your password again and is logged.">
    @can('credentials.edit')
        <x-slot name="actions">
            <a href="{{ route('vault.create', ['client_id' => request('client_id')]) }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">+ Add credential</a>
        </x-slot>
    @endcan

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-4">
        <form method="GET" action="{{ route('vault.index') }}" class="flex flex-col sm:flex-row gap-2">
            <input type="text" name="q" value="{{ $search }}" placeholder="Label, host or client…" class="input sm:w-80">
            <button class="btn-primary">Search</button>
        </form>
    </section>

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-5 py-3 text-left font-semibold">Credential</th>
                        <th class="px-5 py-3 text-left font-semibold">Client</th>
                        <th class="px-5 py-3 text-left font-semibold">Username / host</th>
                        <th class="px-5 py-3 text-left font-semibold">Secret</th>
                        <th class="px-5 py-3 text-left font-semibold">Changed</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($credentials as $credential)
                        <tr class="border-t border-slate-100 align-top">
                            <td class="px-5 py-3">
                                <div class="font-medium text-slate-900">{{ $credential->label }}</div>
                                <div class="text-xs text-slate-500">{{ $credential->kindLabel() }}{{ $credential->installation ? ' · ' . $credential->installation->name : '' }}</div>
                            </td>
                            <td class="px-5 py-3 text-slate-700">{{ $credential->client?->name }}{{ $credential->branch ? ' · ' . $credential->branch->name : '' }}</td>
                            <td class="px-5 py-3 text-slate-600 break-all">{{ $credential->username ?? '—' }}{{ $credential->host ? ' @ ' . $credential->host : '' }}</td>
                            <td class="px-5 py-3 text-slate-400 tracking-widest">••••••••</td>
                            <td class="px-5 py-3 text-slate-600 whitespace-nowrap">{{ $credential->secret_changed_at?->format('Y-m-d') ?? '—' }}</td>
                            <td class="px-5 py-3 text-right whitespace-nowrap">
                                @can('vault.reveal')
                                    <a href="{{ route('vault.reveal', $credential) }}" class="text-indigo-700 hover:underline">Reveal</a>
                                @endcan
                                @can('credentials.edit')
                                    <a href="{{ route('vault.edit', $credential) }}" class="ml-3 text-indigo-700 hover:underline">Edit</a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-8 text-center text-slate-500">No credentials stored.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $credentials->links() }}</div>
    </section>
</x-page>
