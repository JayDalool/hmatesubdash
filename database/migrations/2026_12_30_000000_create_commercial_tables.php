<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Quotations, contracts, payment schedules and attachments.
 *
 * HUB records invoice numbers from the accounting system; it does not issue invoices. Each
 * quotation and contract carries its own currency. Payments are matched to a contract's
 * instalments oldest first (see Contract::schedule()), so no allocation table is needed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('number')->unique();
            $table->string('status')->default('draft'); // draft, sent, accepted, rejected
            $table->date('issue_date');
            $table->date('valid_until')->nullable();
            $table->string('currency', 3);
            $table->decimal('tax_percent', 5, 2)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('quotation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('subscription_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description')->nullable();
            $table->string('term')->default('monthly'); // monthly, annual
            $table->unsignedInteger('periods')->default(1); // how many terms
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price', 12, 2); // per term
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            // One contract per accepted quotation; the index stops a double accept.
            $table->foreignId('quotation_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('number')->unique();
            $table->string('status')->default('active'); // draft, active, completed, cancelled, terminated
            $table->date('issue_date');
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->decimal('value', 12, 2);
            $table->string('currency', 3);
            $table->text('terms')->nullable();
            $table->text('notes')->nullable();
            $table->text('status_reason')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payment_instalments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $table->date('due_date');
            $table->decimal('amount', 12, 2);
            $table->string('description')->nullable();
            $table->string('invoice_reference')->nullable();
            $table->timestamps();

            $table->index(['contract_id', 'due_date']);
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->morphs('attachable');
            $table->string('original_name');
            $table->string('path');
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size');
            $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('client_product_subscriptions', function (Blueprint $table) {
            $table->foreignId('contract_id')->nullable()->after('subscription_plan_id')->constrained()->nullOnDelete();
        });

        // Cancelled and terminated join the statuses, so the column is no longer an enum.
        Schema::table('client_product_subscriptions', function (Blueprint $table) {
            $table->string('status')->default('active')->change();
        });

        Schema::table('client_product_subscription_logs', function (Blueprint $table) {
            $table->date('effective_date')->nullable()->after('action');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('contract_id')->nullable()->after('client_id')->constrained()->nullOnDelete();
            $table->string('reference')->nullable()->after('method');
            $table->string('invoice_reference')->nullable()->after('reference');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contract_id');
            $table->dropColumn(['reference', 'invoice_reference']);
        });

        Schema::table('client_product_subscription_logs', function (Blueprint $table) {
            $table->dropColumn('effective_date');
        });

        // Statuses the old enum does not know fall back to what the screens showed for them.
        DB::table('client_product_subscriptions')->whereIn('status', ['cancelled', 'terminated'])->update(['status' => 'expired']);
        Schema::table('client_product_subscriptions', function (Blueprint $table) {
            $table->enum('status', ['active', 'expiring', 'expired', 'suspended'])->default('active')->change();
        });

        Schema::table('client_product_subscriptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contract_id');
        });

        Schema::dropIfExists('attachments');
        Schema::dropIfExists('payment_instalments');
        Schema::dropIfExists('contracts');
        Schema::dropIfExists('quotation_items');
        Schema::dropIfExists('quotations');
    }
};
