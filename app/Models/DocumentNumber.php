<?php

namespace App\Models;

// Numbers like Q-2026-0007: prefix, year, and a counter that restarts each year.
class DocumentNumber
{
    public static function next(string $modelClass, string $prefix): string
    {
        $year = now()->year;
        $last = $modelClass::where('number', 'like', "{$prefix}-{$year}-%")
            // Longest first, so Q-2026-10000 sorts above Q-2026-9999 (a plain text sort would not).
            ->orderByRaw('LENGTH(number) DESC')
            ->orderByDesc('number')
            ->value('number');

        $counter = $last ? ((int) substr($last, strrpos($last, '-') + 1)) + 1 : 1;

        return sprintf('%s-%d-%04d', $prefix, $year, $counter);
    }
}
