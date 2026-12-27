<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('viewer')->after('email');
            $table->json('granted_permissions')->nullable()->after('role');
            $table->json('revoked_permissions')->nullable()->after('granted_permissions');
        });

        // Every existing account had full access before roles existed. Keep that on deploy so
        // nobody is locked out; an admin then lowers each account on the Users page.
        DB::table('users')->update(['role' => 'admin']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'granted_permissions', 'revoked_permissions']);
        });
    }
};
