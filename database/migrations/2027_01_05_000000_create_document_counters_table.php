<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The last number handed out per prefix and year (Q-2027-0007 -> Q, 2027, 7). DocumentNumber
// locks the row while it takes the next number, so two requests at the same moment get
// different numbers on MySQL too. No backfill: the first number taken also checks the
// highest number already stored.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_counters', function (Blueprint $table) {
            $table->string('prefix', 10);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last')->default(0);
            $table->primary(['prefix', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_counters');
    }
};
