<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('db_host');
            $table->string('db_port');
            $table->string('db_name');
            $table->string('db_username');
            $table->string('db_password');
            $table->date('subscription_start_date');
            $table->date('subscription_end_date')->nullable();
            $table->date('renewal_date')->nullable();
            $table->decimal('price_per_month', 8, 2);
            $table->timestamps();
        });
    }


    public function down(): void
    {
        Schema::dropIfExists('clients');
    }
};
