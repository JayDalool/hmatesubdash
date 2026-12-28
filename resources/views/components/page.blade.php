@props(['eyebrow' => null, 'title', 'subtitle' => null])

{{-- Shared page frame for the newer screens: sidebar, header, flash messages and errors. --}}
<x-app-layout>
    <div class="flex min-h-screen bg-slate-50">
        @include('layouts.sidebar')

        <main class="flex-1 min-w-0 p-6 lg:p-8 space-y-6">
            <section class="rounded-3xl bg-gradient-to-r from-indigo-600 via-blue-600 to-cyan-500 text-white shadow-xl px-6 py-7">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
                    <div>
                        @if($eyebrow)
                            <p class="text-sm text-blue-100 mb-2">{{ $eyebrow }}</p>
                        @endif
                        <h1 class="text-3xl font-bold tracking-tight">{{ $title }}</h1>
                        @if($subtitle)
                            <p class="mt-2 text-sm text-blue-100 max-w-3xl">{{ $subtitle }}</p>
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
        </main>
    </div>
</x-app-layout>
