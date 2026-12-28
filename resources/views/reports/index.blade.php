<x-page eyebrow="Reports" title="Reports" subtitle="Each report opens on screen and downloads as CSV for Excel. You see only the reports your role allows.">
    <section class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
        @forelse($reports as $key => $report)
            <a href="{{ route('reports.show', $key) }}" class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 hover:bg-slate-50">
                <p class="font-semibold text-slate-900">{{ $report['title'] }}</p>
            </a>
        @empty
            <p class="text-sm text-slate-500">No reports are available for your role.</p>
        @endforelse
    </section>
</x-page>
