<x-page eyebrow="Reports" :title="$definition['title']" :subtitle="$rows->count() . ' ' . Str::plural('row', $rows->count())">
    <x-slot name="actions">
        <a href="{{ route('reports.show', [$report] + request()->query() + ['format' => 'csv']) }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">Download CSV</a>
        <a href="{{ route('reports.index') }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">All reports</a>
    </x-slot>

    @if($definition['filters'])
        <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-4">
            <form method="GET" action="{{ route('reports.show', $report) }}" class="flex flex-col sm:flex-row sm:flex-wrap gap-2 sm:items-end">
                @if(in_array('dates', $definition['filters']))
                    <div><label class="form-label" for="from">From</label><input id="from" type="date" name="from" value="{{ request('from', today()->startOfMonth()->toDateString()) }}" class="input"></div>
                    <div><label class="form-label" for="to">To</label><input id="to" type="date" name="to" value="{{ request('to', today()->toDateString()) }}" class="input"></div>
                @endif
                @if(in_array('product', $definition['filters']))
                    <div>
                        <label class="form-label" for="product_id">Product</label>
                        <select id="product_id" name="product_id" class="input">
                            <option value="">All products</option>
                            @foreach($products as $product)
                                <option value="{{ $product->id }}" @selected((int) request('product_id') === $product->id)>{{ $product->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                @if(in_array('status', $definition['filters']))
                    <div>
                        <label class="form-label" for="status">Status</label>
                        <select id="status" name="status" class="input">
                            <option value="">Any status</option>
                            @foreach($statuses as $value => $label)
                                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                @if(in_array('days', $definition['filters']))
                    <div><label class="form-label" for="days">Ending within (days)</label><input id="days" type="number" min="1" max="730" name="days" value="{{ request('days', 60) }}" class="input"></div>
                @endif
                <button class="btn-primary">Apply</button>
            </form>
        </section>
    @endif

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>@foreach($columns as $column)<th class="px-4 py-3 text-left font-semibold whitespace-nowrap">{{ $column }}</th>@endforeach</tr>
                </thead>
                <tbody>
                    @forelse($rows->take(500) as $row)
                        <tr class="border-t border-slate-100">
                            @foreach($row as $cell)<td class="px-4 py-2 text-slate-700 {{ is_float($cell) ? 'text-right whitespace-nowrap' : '' }}">{{ is_float($cell) ? number_format($cell, 2) : ($cell ?? '—') }}</td>@endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($columns) }}" class="px-4 py-8 text-center text-slate-500">No rows.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($rows->count() > 500)<p class="px-4 py-3 text-sm text-slate-500">Showing the first 500 rows. The CSV has all {{ $rows->count() }}.</p>@endif
    </section>
</x-page>
