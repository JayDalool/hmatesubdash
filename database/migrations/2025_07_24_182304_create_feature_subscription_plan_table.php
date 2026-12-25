<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up()
{
    Schema::create('feature_subscription_plan', function (Blueprint $table) {
        $table->id();
        // Linked in 2025_07_31_062300, once the features and subscription_plans tables exist.
        $table->foreignId('feature_id');
        $table->foreignId('subscription_plan_id');
        $table->timestamps();
    });
}


    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('feature_subscription_plan');
    }
};
