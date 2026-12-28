<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// A payment keeps the currency it was recorded in, like quotations, contracts and leads, so
// changing the Settings currency later does not relabel it. Existing payments take their
// contract's currency, or the Settings currency of today.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('currency', 3)->nullable()->after('amount');
        });

        $default = strtoupper(DB::table('settings')->where('key', 'currency')->value('value') ?? config('commercial.default_currency'));
        DB::table('payments')->whereNotNull('contract_id')->update([
            'currency' => DB::table('contracts')->select('currency')->whereColumn('contracts.id', 'payments.contract_id')->limit(1),
        ]);
        DB::table('payments')->whereNull('currency')->update(['currency' => $default]);
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('currency');
        });
    }
};
