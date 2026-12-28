<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

// Numbers like Q-2026-0007: prefix, year, and a counter that restarts each year.
class DocumentNumber
{
    // Saves a new record under the next free number. Two saves at the same moment can read the
    // same last number; the unique index on number rejects the second, which then takes the next
    // one. Each try runs in its own savepoint, so a rejected insert does not spoil an outer
    // transaction.
    public static function save(Model $model, string $prefix, int $attempts = 5): void
    {
        for ($try = 1; ; $try++) {
            $model->number = self::next($model::class, $prefix);

            try {
                DB::transaction(fn () => $model->save());

                return;
            } catch (UniqueConstraintViolationException $e) {
                // Another unique column (not the number) is a real conflict: let the caller see it.
                if ($try >= $attempts || ! $model::where('number', $model->number)->exists()) {
                    throw $e;
                }
            }
        }
    }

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
