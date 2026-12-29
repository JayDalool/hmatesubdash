<?php

namespace App\Support;

// Axis and label helpers for the dashboard's server-rendered charts.
class Chart
{
    public const TICKS = 4;

    // The gridline step and the axis top for a largest value: a clean step (1, 2, 2.5 or 5 times
    // a power of ten, at least 1) so the ticks read 0 / 5K / 10K, never 0 / 4,497 / 8,994.
    // An empty chart gets step 0, and only its baseline is labelled.
    public static function axis(float $max): array
    {
        if ($max <= 0) {
            return [0, 0];
        }

        $raw = $max / self::TICKS;
        $power = 10 ** floor(log10($raw));
        $step = $power;
        foreach ([1, 2, 2.5, 5, 10] as $multiple) {
            // 2.5 only from 25 up, so a tick is never a fraction (0 / 2.5 / 5 for counts).
            if ($multiple === 2.5 && $power < 10) {
                continue;
            }
            if ($multiple * $power >= $raw) {
                $step = $multiple * $power;
                break;
            }
        }
        $step = max(1, $step);

        return [$step, $step * self::TICKS];
    }

    // 17988 => "18K", 2499 => "2.5K", 499 => "499".
    public static function compact(float $value): string
    {
        $value = round($value);
        $short = fn (float $v, string $suffix) => rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.') . $suffix;

        // From 999,950 up "1M", not "1000K".
        if (abs($value) >= 999_950) {
            return $short($value / 1_000_000, 'M');
        }

        return abs($value) >= 1_000 ? $short($value / 1_000, 'K') : (string) (int) $value;
    }

    // Height of a value on an axis, in percent.
    public static function percent(float $value, float $top): float
    {
        return $top > 0 ? round(min(100, max(0, $value / $top * 100)), 2) : 0;
    }
}
