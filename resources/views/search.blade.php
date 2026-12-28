<x-page eyebrow="Search" :title="$q !== '' ? 'Results for “' . $q . '”' : 'Search'" subtitle="Clients, branches, contacts, quotations, contracts, payments, tickets, installations, backups, leads and live access, as far as your role allows.">
    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-4">
        <form method="GET" action="{{ route('search') }}" class="flex gap-2">
            <input type="search" name="q" value="{{ $q }}" class="input" placeholder="Name, number, invoice ref., email, phone…" aria-label="Search" autofocus>
            <button class="btn-primary">Search</button>
        </form>
    </section>

    @if($q !== '' && mb_strlen($q) < 2)
        <p class="text-sm text-slate-500">Type at least 2 characters.</p>
    @elseif($q !== '' && empty($groups))
        <p class="text-sm text-slate-500">Nothing found.</p>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        @foreach($groups as $group)
            <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
                <h2 class="font-semibold text-slate-900 mb-2">{{ $group['title'] }}</h2>
                <ul class="divide-y divide-slate-100 text-sm">
                    @foreach($group['items'] as $item)
                        <li class="py-2"><a href="{{ $item['url'] }}" class="text-indigo-700 hover:underline">{{ $item['label'] }}</a>@if($item['detail'])<span class="text-slate-500"> · {{ $item['detail'] }}</span>@endif</li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
</x-page>
