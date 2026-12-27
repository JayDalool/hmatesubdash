<x-page eyebrow="Credential vault" :title="$credential->label" :subtitle="$credential->client->name . ($credential->branch ? ' · ' . $credential->branch->name : '') . ' · this view has been logged'">
    <section class="form-card space-y-3 text-sm" x-data="{ shown: false, copied: false }">
        <dl class="grid grid-cols-3 gap-y-2">
            <dt class="text-slate-500">Kind</dt><dd class="col-span-2">{{ $credential->kindLabel() }}</dd>
            <dt class="text-slate-500">Username</dt><dd class="col-span-2 break-all">{{ $credential->username ?? '—' }}</dd>
            <dt class="text-slate-500">Host</dt><dd class="col-span-2 break-all">{{ $credential->host ?? '—' }}</dd>
            <dt class="text-slate-500">Secret</dt>
            <dd class="col-span-2">
                <code class="block break-all rounded-lg bg-slate-50 border border-slate-200 px-3 py-2" x-text="shown ? @js($credential->secret) : '••••••••••••'"></code>
                <div class="mt-2 flex gap-3">
                    <button type="button" class="text-indigo-700 hover:underline" x-on:click="shown = ! shown" x-text="shown ? 'Hide' : 'Show'"></button>
                    <button type="button" class="text-indigo-700 hover:underline" x-on:click="navigator.clipboard.writeText(@js($credential->secret)); copied = true; setTimeout(() => copied = false, 2000)" x-text="copied ? 'Copied' : 'Copy'"></button>
                </div>
            </dd>
        </dl>
        @if($credential->notes)<p class="text-slate-600 whitespace-pre-line">{{ $credential->notes }}</p>@endif
        <a href="{{ route('vault.index', ['client_id' => $credential->client_id]) }}" class="btn-secondary inline-block">Done</a>
    </section>
</x-page>
