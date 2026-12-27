<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// One row per reminder sent, so the daily run never sends the same reminder twice and the
// client timeline can show what was sent and to whom.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reminder_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->morphs('remindable');
            // What the reminder was for, e.g. "ends_in_30". Unique per remindable, so a rerun
            // of the same day sends nothing new.
            $table->string('kind');
            $table->json('recipients');
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->unique(['remindable_type', 'remindable_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminder_logs');
    }
};
