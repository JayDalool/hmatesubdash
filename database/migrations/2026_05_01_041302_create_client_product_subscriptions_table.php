<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The canonical table is created by 2026_03_19_000100_create_client_product_subscriptions_table.
        // This later duplicate migration must remain a no-op so fresh and existing deployments do not fail.
    }

    public function down(): void
    {
        // Intentionally left blank because this migration does not own the table lifecycle.
    }
};
