<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The price histories log a subscription's price (client_product_subscriptions.price,
 * decimal(10,2)) in decimal(8,2) columns, so on MySQL a price change or a history entry for a
 * license priced over 999,999.99 failed ("Out of range value"). They now hold what the license does.
 *
 * down() fails once a price over 999,999.99 has been logged: such rows cannot be narrowed.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->prices(10);
    }

    public function down(): void
    {
        $this->prices(8);
    }

    private function prices(int $digits): void
    {
        Schema::table('subscription_price_histories', function (Blueprint $table) use ($digits) {
            $table->decimal('old_price', $digits, 2)->change();
            $table->decimal('new_price', $digits, 2)->change();
        });

        Schema::table('subscription_histories', function (Blueprint $table) use ($digits) {
            $table->decimal('old_price', $digits, 2)->nullable()->change();
            $table->decimal('new_price', $digits, 2)->change();
        });
    }
};
