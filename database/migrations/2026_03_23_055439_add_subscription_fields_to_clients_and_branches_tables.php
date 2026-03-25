<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (!Schema::hasColumn('clients', 'discount_percent')) {
                $table->decimal('discount_percent', 5, 2)->default(0)->after('price_per_month');
            }

            if (!Schema::hasColumn('clients', 'term')) {
                $table->string('term')->default('monthly')->after('discount_percent');
            }

            if (!Schema::hasColumn('clients', 'is_suspended')) {
                $table->boolean('is_suspended')->default(false)->after('term');
            }

            if (!Schema::hasColumn('clients', 'suspended_features')) {
                $table->json('suspended_features')->nullable()->after('is_suspended');
            }

            if (!Schema::hasColumn('clients', 'renewal_date')) {
                $table->date('renewal_date')->nullable()->after('subscription_end_date');
            }

            if (!Schema::hasColumn('clients', 'link')) {
                $table->string('link')->nullable()->after('renewal_date');
            }
        });

        Schema::table('branches', function (Blueprint $table) {
            if (!Schema::hasColumn('branches', 'discount_percent')) {
                $table->decimal('discount_percent', 5, 2)->default(0)->after('price_per_month');
            }

            if (!Schema::hasColumn('branches', 'term')) {
                $table->string('term')->default('monthly')->after('discount_percent');
            }

            if (!Schema::hasColumn('branches', 'is_suspended')) {
                $table->boolean('is_suspended')->default(false)->after('term');
            }

            if (!Schema::hasColumn('branches', 'renewal_date')) {
                $table->date('renewal_date')->nullable()->after('subscription_end_date');
            }

            if (!Schema::hasColumn('branches', 'link')) {
                $table->string('link')->nullable()->after('renewal_date');
            }
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $columns = [
                'discount_percent',
                'term',
                'is_suspended',
                'suspended_features',
                'renewal_date',
                'link',
            ];

            foreach ($columns as $column) {
                if (Schema::hasColumn('clients', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('branches', function (Blueprint $table) {
            $columns = [
                'discount_percent',
                'term',
                'is_suspended',
                'renewal_date',
                'link',
            ];

            foreach ($columns as $column) {
                if (Schema::hasColumn('branches', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
