<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'pendatang', 'ketua_rt', 'bendahara') NOT NULL DEFAULT 'ketua_rt'");
        }

        DB::table('users')
            ->where('role', 'admin')
            ->update(['role' => 'pendatang']);

        DB::table('users')
            ->where('username', 'admin')
            ->update([
                'name' => 'Petugas Sensus (Pendatang)',
                'username' => 'pendatang',
                'email' => 'pendatang@sipandu.test',
            ]);

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('pendatang', 'ketua_rt', 'bendahara') NOT NULL DEFAULT 'ketua_rt'");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'pendatang', 'ketua_rt', 'bendahara') NOT NULL DEFAULT 'ketua_rt'");
        }

        DB::table('users')
            ->where('role', 'pendatang')
            ->update(['role' => 'admin']);

        DB::table('users')
            ->where('username', 'pendatang')
            ->update([
                'name' => 'Administrator Sistem',
                'username' => 'admin',
                'email' => 'admin@sipandu.test',
            ]);

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'ketua_rt', 'bendahara') NOT NULL DEFAULT 'ketua_rt'");
        }
    }
};
