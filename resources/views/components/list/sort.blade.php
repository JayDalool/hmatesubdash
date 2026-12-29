@props(['column', 'label', 'sorting', 'align' => 'left'])

{{-- A sortable column header. $sorting: ['column' => sorted column, 'dir' => asc|desc, 'columns' =>
     column => direction of its first click]. The link sorts by this column, or flips the direction
     when it is the sorted one, keeping the view, search and filters. --}}
@php
    $active = $sorting['column'] === $column;
    $dir = $sorting['dir'];
    $next = $active ? ($dir === 'asc' ? 'desc' : 'asc') : $sorting['columns'][$column];
@endphp
<th scope="col" @if($active) aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif @class(['!text-right' => $align === 'right'])>
    <a href="{{ \App\Support\ListPage::url(['sort' => $column, 'dir' => $next]) }}"
       @class(['inline-flex items-center gap-1 rounded-sm hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600', 'text-gray-900' => $active])>
        {{ $label }}
        @if(! $active)
            <x-heroicon-m-chevron-up-down class="h-3.5 w-3.5 text-gray-400" aria-hidden="true" />
        @elseif($dir === 'asc')
            <x-heroicon-m-arrow-up class="h-3.5 w-3.5 text-blue-700" aria-hidden="true" />
        @else
            <x-heroicon-m-arrow-down class="h-3.5 w-3.5 text-blue-700" aria-hidden="true" />
        @endif
    </a>
</th>
