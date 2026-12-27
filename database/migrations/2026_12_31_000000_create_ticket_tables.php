<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * H-Mate installations and the tickets they send.
 *
 * Each customer runs their own H-Mate. An installation row identifies one of them: it holds the
 * hash of the API key that H-Mate (or its AI agent) uses to post tickets here, and the webhook
 * URL and secret HUB uses to send staff replies back through the customer's tunnel address.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('instance_id')->unique(); // the installation's own id, as H-Mate knows it
            $table->string('webhook_url')->nullable();
            $table->string('api_key_hash', 64)->nullable()->unique();
            $table->string('api_key_last4', 4)->nullable();
            $table->text('webhook_secret')->nullable(); // encrypted
            $table->string('status')->default('active'); // active, retired
            $table->timestamp('last_seen_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('installation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('client_product_subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->string('external_id')->nullable(); // H-Mate's ticket id
            $table->string('source')->default('hmate'); // hmate, manual
            $table->string('subject');
            $table->string('category')->nullable();
            $table->string('priority')->default('medium');
            $table->string('status')->default('new');
            $table->string('department')->nullable();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reporter_name')->nullable();
            $table->string('reporter_email')->nullable();
            $table->timestamp('escalated_at')->nullable();
            $table->timestamp('first_response_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();

            $table->unique(['installation_id', 'external_id']);
            $table->index(['status', 'priority']);
        });

        Schema::create('ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->string('author_type'); // customer, staff, system
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('author_name')->nullable();
            $table->text('body');
            $table->boolean('is_internal')->default(false);
            $table->string('external_id')->nullable(); // H-Mate's message id, to drop repeats
            $table->timestamps();

            $table->unique(['ticket_id', 'external_id']);
        });

        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('installation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('event');
            $table->json('payload');
            $table->string('status')->default('pending'); // pending, delivered, failed
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedSmallInteger('last_response_code')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'next_attempt_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('ticket_messages');
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('installations');
    }
};
