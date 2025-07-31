<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
{
    Schema::table('clients', function (Blueprint $table) {
        if (!Schema::hasColumn('clients', 'term')) {
            $table->string('term')->nullable()->after('price_per_month');
        }

        if (!Schema::hasColumn('clients', 'is_suspended')) {
            $table->boolean('is_suspended')->default(false)->after('term');
        }
    });
}

public function down(): void
{
    Schema::table('clients', function (Blueprint $table) {
        $table->dropColumn(['term', 'is_suspended']);
    });
}


};
