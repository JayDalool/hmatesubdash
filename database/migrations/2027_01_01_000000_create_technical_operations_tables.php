<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Server profile per installation, the credential vault, and backup monitoring.
 *
 * Secrets live only in vault_credentials.secret (encrypted with APP_KEY). Every reveal and change
 * is written to the activity log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('installations', function (Blueprint $table) {
            $table->string('environment')->default('production')->after('status'); // production, test, training
            $table->string('hosting')->nullable()->after('environment'); // on_premise, cloud, other
            $table->string('server_name')->nullable();
            $table->string('operating_system')->nullable();
            $table->string('cpu')->nullable();
            $table->unsignedInteger('ram_gb')->nullable();
            $table->unsignedInteger('disk_gb')->nullable();
            $table->string('app_version')->nullable();
            $table->string('database_engine')->nullable();
            $table->string('tailscale_name')->nullable();
            $table->string('tunnel_hostname')->nullable();
            $table->text('technical_notes')->nullable();
        });

        Schema::create('vault_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('installation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('label');
            $table->string('kind'); // server, database, admin_account, api_key, other
            $table->string('username')->nullable();
            $table->string('host')->nullable();
            $table->text('secret'); // encrypted
            $table->text('notes')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('secret_changed_at')->nullable();
            $table->timestamp('last_revealed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('backup_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('installation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('type'); // local, cloud, nas, other
            $table->string('schedule')->nullable(); // as agreed, e.g. "Daily 02:00"
            $table->unsignedInteger('expected_every_hours')->default(24);
            $table->string('location')->nullable();
            $table->unsignedInteger('capacity_gb')->nullable();
            $table->text('configuration')->nullable();
            $table->string('status')->default('pending'); // successful, failed, pending, not_configured
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            // Installations report backups by name; this keeps two reports at once to one record.
            $table->unique(['installation_id', 'name']);
        });

        Schema::create('backup_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('backup_target_id')->constrained()->cascadeOnDelete();
            $table->string('status');
            $table->timestamp('checked_at');
            $table->timestamp('last_success_at')->nullable();
            $table->string('source')->default('manual'); // manual, api
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('backup_followups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('backup_target_id')->constrained()->cascadeOnDelete();
            $table->string('action');
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->text('resolution_note')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_followups');
        Schema::dropIfExists('backup_checks');
        Schema::dropIfExists('backup_targets');
        Schema::dropIfExists('vault_credentials');

        Schema::table('installations', function (Blueprint $table) {
            $table->dropColumn([
                'environment', 'hosting', 'server_name', 'operating_system', 'cpu', 'ram_gb', 'disk_gb',
                'app_version', 'database_engine', 'tailscale_name', 'tunnel_hostname', 'technical_notes',
            ]);
        });
    }
};
