<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * These columns are created before the tables they point to. SQLite allows that link up front,
 * but MySQL and MariaDB need both tables to exist, so the links are added here instead.
 */
return new class extends Migration
{
    private const LINKS = [
        ['subscription_price_histories', 'branch_id', 'branches'],
        ['contacts', 'branch_id', 'branches'],
        ['payments', 'branch_id', 'branches'],
        ['feature_subscription_plan', 'feature_id', 'features'],
        ['feature_subscription_plan', 'subscription_plan_id', 'subscription_plans'],
    ];

    public function up(): void
    {
        foreach (self::LINKS as [$table, $column, $target]) {
            // Installs from before this migration already have the links.
            if (! $this->isLinked($table, $column)) {
                Schema::table($table, function (Blueprint $blueprint) use ($column, $target) {
                    $blueprint->foreign($column)->references('id')->on($target)->onDelete('cascade');
                });
            }
        }
    }

    // Nothing to undo. On existing installs these links came from the original migrations, and
    // removing them here would drop keys this migration never added. On new installs they go away
    // with their tables when the earlier migrations are rolled back.
    public function down(): void
    {
    }

    private function isLinked(string $table, string $column): bool
    {
        return collect(Schema::getForeignKeys($table))->contains(fn (array $key) => $key['columns'] === [$column]);
    }
};
