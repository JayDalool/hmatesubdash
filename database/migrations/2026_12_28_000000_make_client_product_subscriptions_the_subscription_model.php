<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Until now there were two subscription models: subscription columns on clients and
 * branches (H-Mate only, one per client and one per branch), and the newer
 * client_product_subscriptions table (any product, but no plan and no branch, and only
 * one row per client and product). This makes client_product_subscriptions the only one.
 *
 * The old columns on clients and branches are left in place, unused, so the copy can be
 * checked against them. Drop them in a later migration once the data is confirmed.
 *
 * down() removes the new columns and the rows this migration created. Values it filled in
 * on licenses that already existed are not reverted: restore the backup for that.
 */
return new class extends Migration
{
    private const SOURCE_CLIENT = 'client_record';
    private const SOURCE_BRANCH = 'branch_record';

    // Tables that get a link to the subscription. The foreign keys are named here because the
    // default name for subscription_price_histories is longer than MySQL's 64-character limit.
    private const LINKED_TABLES = ['payments', 'subscription_histories', 'subscription_price_histories'];

    private const ADDED_COLUMNS = ['subscription_plan_id', 'term', 'discount_percent', 'renewal_date', 'suspended_features'];

    private ?array $planIds = null;

    public function up(): void
    {
        // Read the old subscriptions before any table changes. SQLite alters a table by rebuilding
        // it, and inside a transaction it cannot switch foreign keys off for that, so rebuilding
        // subscription_plans would clear clients.subscription_plan_id (ON DELETE SET NULL).
        $clients = DB::table('clients')->where(fn ($q) => $this->hasOldSubscription($q))->get();
        $branches = DB::table('branches')->where(fn ($q) => $this->hasOldSubscription($q))->get();

        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });

        Schema::table('features', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });

        Schema::table('client_product_subscriptions', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->after('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->nullable()->after('product_id')->constrained()->nullOnDelete();
            $table->string('term')->nullable()->after('subscription_plan_id');
            $table->decimal('list_price', 10, 2)->nullable()->after('price');
            $table->decimal('discount_percent', 5, 2)->default(0)->after('list_price');
            $table->date('renewal_date')->nullable()->after('end_date');
            $table->json('suspended_features')->nullable()->after('status');
            $table->string('migrated_from')->nullable()->after('notes');

            // MySQL uses the unique index for the client_id foreign key, so give that key its
            // own index before dropping the one-row-per-client-and-product rule.
            $table->index('client_id');
        });

        Schema::table('client_product_subscriptions', function (Blueprint $table) {
            $table->dropUnique(['client_id', 'product_id']);
        });

        foreach (self::LINKED_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->foreignId('client_product_subscription_id')->nullable()->after('client_id')
                    ->constrained('client_product_subscriptions', 'id', "{$tableName}_subscription_foreign")
                    ->nullOnDelete();
            });
        }

        $this->copyOldSubscriptions($clients, $branches);
    }

    // Rolling back removes the copied rows, and with them every renewal and price change made
    // since (the old columns are no longer written). To undo this release, restore the backup taken
    // before it instead; this is for development only.
    public function down(): void
    {
        foreach (self::LINKED_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                // SQLite finds a foreign key only by its columns; MySQL needs the name.
                $table->dropForeign(DB::getDriverName() === 'sqlite'
                    ? ['client_product_subscription_id']
                    : "{$tableName}_subscription_foreign");
                $table->dropColumn('client_product_subscription_id');
            });
        }

        DB::table('client_product_subscriptions')
            ->whereIn('migrated_from', [self::SOURCE_CLIENT, self::SOURCE_BRANCH])
            ->delete();

        Schema::table('client_product_subscriptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
            $table->dropConstrainedForeignId('subscription_plan_id');
            $table->dropColumn(['term', 'list_price', 'discount_percent', 'renewal_date', 'suspended_features', 'migrated_from']);
        });

        // Fails if a client now holds two subscriptions to the same product; remove the
        // extra rows first in that case.
        Schema::table('client_product_subscriptions', function (Blueprint $table) {
            $table->unique(['client_id', 'product_id']);
            $table->dropIndex(['client_id']);
        });

        Schema::table('features', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_id');
        });

        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_id');
        });
    }

    private function copyOldSubscriptions(Collection $clients, Collection $branches): void
    {
        $hasPlans = DB::table('subscription_plans')->exists();
        $hasFeatures = DB::table('features')->exists();

        if ($clients->isEmpty() && $branches->isEmpty() && ! $hasPlans && ! $hasFeatures) {
            return;
        }

        // Every plan, feature and subscription in the old model was for H-Mate.
        $hmateId = $this->hmateProductId();
        DB::table('subscription_plans')->whereNull('product_id')->update(['product_id' => $hmateId]);
        DB::table('features')->whereNull('product_id')->update(['product_id' => $hmateId]);

        foreach ($clients as $client) {
            $subscriptionId = $this->copyRow($client, $hmateId, $client->id, null, self::SOURCE_CLIENT);

            DB::table('payments')->where('client_id', $client->id)->whereNull('branch_id')
                ->update(['client_product_subscription_id' => $subscriptionId]);
            foreach (['subscription_histories', 'subscription_price_histories'] as $history) {
                DB::table($history)->where('client_id', $client->id)->whereNull('branch_id')
                    ->update(['client_product_subscription_id' => $subscriptionId]);
            }
        }

        foreach ($branches as $branch) {
            $subscriptionId = $this->copyRow($branch, $hmateId, $branch->client_id, $branch->id, self::SOURCE_BRANCH);

            DB::table('payments')->where('branch_id', $branch->id)
                ->update(['client_product_subscription_id' => $subscriptionId]);
            foreach (['subscription_histories', 'subscription_price_histories'] as $history) {
                DB::table($history)->where('branch_id', $branch->id)
                    ->update(['client_product_subscription_id' => $subscriptionId]);
            }
        }
    }

    private function hasOldSubscription($query): void
    {
        $query->whereNotNull('subscription_plan_id')
            ->orWhereNotNull('subscription_start_date')
            ->orWhereNotNull('subscription_end_date')
            // The price history screen could set a price with no plan or dates.
            ->orWhere('price_per_month', '>', 0);
    }

    private function copyRow(object $old, int $productId, int $clientId, ?int $branchId, string $source): int
    {
        // branches.subscription_plan_id never had a foreign key, so it can name a deleted plan.
        // The new column has one; copying such an id would stop the whole migration.
        $this->planIds ??= DB::table('subscription_plans')->pluck('id')->flip()->all();
        $planId = isset($this->planIds[$old->subscription_plan_id]) ? $old->subscription_plan_id : null;

        $values = [
            'subscription_plan_id' => $planId,
            'term' => $old->term ?: 'monthly',
            // price_per_month held the price for the whole term (12 months for annual).
            'price' => $old->price_per_month,
            'discount_percent' => $old->discount_percent ?? 0,
            'start_date' => $old->subscription_start_date,
            'end_date' => $old->subscription_end_date,
            'renewal_date' => $old->renewal_date,
            'status' => $this->status((bool) $old->is_suspended, $old->subscription_end_date),
            'suspended_features' => property_exists($old, 'suspended_features') ? $old->suspended_features : null,
        ];

        // A client-wide H-Mate license added through the newer screens already describes this
        // subscription. Keep its dates and price, and fill in only what it doesn't have.
        $existing = $branchId === null
            ? DB::table('client_product_subscriptions')
                ->where('client_id', $clientId)->where('product_id', $productId)->whereNull('branch_id')
                ->first()
            : null;

        if ($existing) {
            $fill = [];
            foreach ($values as $column => $value) {
                if ($column === 'status' || $value === null) {
                    continue;
                }
                // Columns this migration adds have only their defaults on the license (a 0% discount,
                // no plan), so the client record's value is the real one.
                if (in_array($column, self::ADDED_COLUMNS, true) || $existing->{$column} === null) {
                    $fill[$column] = $value;
                }
            }
            // The client record is what the screens used to show as suspended.
            if ($values['status'] === 'suspended') {
                $fill['status'] = 'suspended';
            }
            DB::table('client_product_subscriptions')->where('id', $existing->id)->update($fill + ['updated_at' => now()]);

            return $existing->id;
        }

        return DB::table('client_product_subscriptions')->insertGetId($values + [
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'product_id' => $productId,
            'notes' => $branchId === null
                ? 'Copied from the client record when subscriptions moved to one table.'
                : 'Copied from the branch record when subscriptions moved to one table.',
            'migrated_from' => $source,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // Same rules as ClientProductSubscription::getCalculatedStatusAttribute().
    private function status(bool $suspended, ?string $endDate): string
    {
        if ($suspended) {
            return 'suspended';
        }
        if (! $endDate) {
            return 'expired';
        }

        $end = Carbon::parse($endDate)->startOfDay();
        $today = Carbon::today();

        if ($end->lt($today)) {
            return 'expired';
        }

        return $today->diffInDays($end, false) <= 90 ? 'expiring' : 'active';
    }

    private function hmateProductId(): int
    {
        $existing = DB::table('products')
            ->whereRaw('lower(code) in (?, ?, ?)', ['hmate', 'h-mate', 'h_mate'])
            ->orWhereRaw('lower(name) in (?, ?, ?)', ['h-mate', 'hmate', 'h mate'])
            ->orderBy('id')
            ->value('id');

        return $existing ?? DB::table('products')->insertGetId([
            'name' => 'H-Mate',
            'code' => 'HMATE',
            'description' => 'Created when subscriptions moved to one table.',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
