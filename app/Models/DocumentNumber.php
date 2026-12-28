<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

// Numbers like Q-2026-0007: prefix, year, and a counter that restarts each year.
class DocumentNumber
{
    // Saves a new record under the next number. The unique index on number stays the last
    // guard: if a stored number was not counted (added outside the app), the save takes the
    // next one. Each try runs in its own savepoint, so a rejected insert does not spoil an
    // outer transaction.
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

    // Takes the next number from the year's row in document_counters. The row is locked until
    // the surrounding transaction ends, so a second request waits for the first to commit and
    // then reads the advanced counter. A plain read of the documents would not do: on MySQL,
    // inside a transaction, it keeps showing the snapshot from the transaction's first read.
    public static function next(string $modelClass, string $prefix): string
    {
        $year = now()->year;

        return DB::transaction(function () use ($modelClass, $prefix, $year) {
            $key = ['prefix' => $prefix, 'year' => $year];
            // Creates the year's row, or locks the existing one, in one statement: it takes the
            // exclusive lock straight away. (INSERT IGNORE takes a shared lock first; two requests
            // both holding it and then asking for FOR UPDATE deadlock.)
            DB::table('document_counters')->upsert([$key + ['last' => 0]], ['prefix', 'year'], ['last' => DB::raw('last')]);
            $counted = (int) DB::table('document_counters')->where($key)->lockForUpdate()->value('last');

            // Numbers stored before the counter existed, or added outside the app.
            $counter = max($counted, self::highestStored($modelClass, $prefix, $year)) + 1;
            DB::table('document_counters')->where($key)->update(['last' => $counter]);

            return sprintf('%s-%d-%04d', $prefix, $year, $counter);
        });
    }

    private static function highestStored(string $modelClass, string $prefix, int $year): int
    {
        $last = $modelClass::where('number', 'like', "{$prefix}-{$year}-%")
            // Longest first, so Q-2026-10000 sorts above Q-2026-9999 (a plain text sort would not).
            ->orderByRaw('LENGTH(number) DESC')
            ->orderByDesc('number')
            ->value('number');

        return $last ? (int) substr($last, strrpos($last, '-') + 1) : 0;
    }
}
