<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('suppliers') || ! Schema::hasColumn('suppliers', 'email')) {
            return;
        }

        DB::statement('ALTER TABLE suppliers MODIFY email VARCHAR(255) NULL');
    }

    public function down(): void
    {
        if (! Schema::hasTable('suppliers') || ! Schema::hasColumn('suppliers', 'email')) {
            return;
        }

        DB::statement("UPDATE suppliers SET email = '' WHERE email IS NULL");
        DB::statement('ALTER TABLE suppliers MODIFY email VARCHAR(255) NOT NULL');
    }
};
