<?php

namespace App\Support;

class Money
{
    public static function format(float|string|null $amount, ?string $currency = null): string
    {
        return number_format((float) $amount, 2) . ($currency ? " {$currency}" : '');
    }

    // Totals per currency, e.g. ['USD' => 1200.0, 'JOD' => 300.0], so amounts in different
    // currencies are never added together.
    public static function byCurrency(iterable $rows, callable $amount, callable $currency): array
    {
        $totals = [];
        foreach ($rows as $row) {
            $code = $currency($row) ?: '—';
            $totals[$code] = round(($totals[$code] ?? 0) + (float) $amount($row), 2);
        }
        ksort($totals);

        return $totals;
    }

    public static function formatTotals(array $totals): string
    {
        if ($totals === []) {
            return '0.00';
        }

        return collect($totals)->map(fn ($v, $code) => self::format($v, $code))->implode(' · ');
    }
}
