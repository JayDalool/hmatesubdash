{{-- Stroke icons for the dashboard. $name: stop, alert, clock, target, check, plus. --}}
<svg class="{{ $class ?? 'h-3.5 w-3.5' }} shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="{{ $stroke ?? 2 }}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="{{ [
        'stop' => 'M12 8v5M12 16h.01M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20z',
        'alert' => 'M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z',
        'clock' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM12 6v6l4 2',
        'target' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM12 18a6 6 0 1 0 0-12 6 6 0 0 0 0 12zM12 14a2 2 0 1 0 0-4 2 2 0 0 0 0 4z',
        'check' => 'M20 6 9 17l-5-5',
        'plus' => 'M12 5v14M5 12h14',
    ][$name] }}"/>
</svg>
