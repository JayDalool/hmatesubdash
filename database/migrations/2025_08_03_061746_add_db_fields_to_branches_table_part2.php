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
    Schema::table('branches', function (Blueprint $table) {
        $table->string('db_port')->nullable();
        $table->string('db_username')->nullable();
        $table->string('db_password')->nullable();
        $table->string('link')->nullable();
    });
}

public function down(): void
{
    Schema::table('branches', function (Blueprint $table) {
        $table->dropColumn(['db_port', 'db_username', 'db_password', 'link']);
    });
}

};
