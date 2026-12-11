<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement(
                "ALTER TABLE users MODIFY COLUMN global_role ENUM('super_admin', 'koordinator_divisi', 'sekretaris_divisi', 'koordinator_acara', 'anggota') NOT NULL DEFAULT 'anggota'"
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement(
                "UPDATE users SET global_role = 'anggota' WHERE global_role = 'sekretaris_divisi'"
            );
            DB::statement(
                "ALTER TABLE users MODIFY COLUMN global_role ENUM('super_admin', 'koordinator_divisi', 'koordinator_acara', 'anggota') NOT NULL DEFAULT 'anggota'"
            );
        }
    }
};

