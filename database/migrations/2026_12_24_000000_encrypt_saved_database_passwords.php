<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['clients', 'branches'];

    public function up(): void
    {
        // Encrypted values are longer than the original varchar(255) allows.
        $this->changeColumn(fn (Blueprint $table) => $table->text('db_password')->nullable()->change());

        // Values that already decrypt are skipped, so an interrupted run can be repeated safely.
        $this->convert(fn (string $value) => $this->decrypt($value) === null ? Crypt::encryptString($value) : $value);
    }

    public function down(): void
    {
        $this->convert(fn (string $value) => $this->decrypt($value) ?? $value);

        $this->changeColumn(fn (Blueprint $table) => $table->string('db_password')->nullable()->change());
    }

    private function convert(callable $transform): void
    {
        DB::transaction(function () use ($transform) {
            foreach (self::TABLES as $table) {
                // An empty string is not valid encrypted data and means the same as no password.
                DB::table($table)->where('db_password', '')->update(['db_password' => null]);

                DB::table($table)->whereNotNull('db_password')->select('id', 'db_password')
                    ->chunkById(200, function ($rows) use ($table, $transform) {
                        foreach ($rows as $row) {
                            DB::table($table)->where('id', $row->id)
                                ->update(['db_password' => $transform($row->db_password)]);
                        }
                    });
            }
        });
    }

    private function decrypt(string $value): ?string
    {
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return null;
        }
    }

    private function changeColumn(callable $definition): void
    {
        // SQLite does not limit varchar length, and changing a column there rebuilds the whole table.
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        foreach (self::TABLES as $table) {
            Schema::table($table, $definition);
        }
    }
};
