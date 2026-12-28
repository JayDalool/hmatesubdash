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

    // A payment is in its contract's currency, or the Settings currency when it has no contract.
    public static function paymentTotals(iterable $payments): string
    {
        return self::formatTotals(self::byCurrency($payments, fn ($p) => $p->amount, fn ($p) => self::paymentCurrency($p)));
    }

    public static function paymentCurrency($payment): string
    {
        return $payment->contract?->currency ?? Settings::currency();
    }

    // Subscription and plan prices have no currency of their own; they are in the Settings currency.
    public static function price(float|string|null $amount): string
    {
        return self::format($amount, Settings::currency());
    }

    public static function formatTotals(array $totals): string
    {
        if ($totals === []) {
            return '0.00';
        }

        return collect($totals)->map(fn ($v, $code) => self::format($v, $code))->implode(' · ');
    }
}
