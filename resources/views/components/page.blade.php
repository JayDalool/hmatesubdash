@props(['eyebrow' => null, 'title', 'subtitle' => null])

{{-- Shared page frame for the newer screens: header, flash messages and errors (the sidebar and top bar come from layouts/app). --}}
<x-app-layout>
    <div class="flex min-h-screen bg-slate-50">

        <div class="flex-1 min-w-0 p-6 lg:p-8 space-y-6">
            <section>
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        @if($eyebrow)
                            <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $eyebrow }}</p>
                        @endif
                        <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ $title }}</h1>
                        @if($subtitle)
                            <p class="mt-1 text-sm text-slate-500 max-w-3xl">{{ $subtitle }}</p>
                        @endif
                    </div>
                    @isset($actions)
                        <div class="flex flex-wrap gap-2">{{ $actions }}</div>
                    @endisset
                </div>
            </section>

            @if(session('success'))
                <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">{{ session('error') }}</div>
            @endif
            @if($errors->any())
                <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
                    <ul class="list-disc pl-5 space-y-1">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{ $slot }}
        </div>
    </div>
</x-app-layout>
