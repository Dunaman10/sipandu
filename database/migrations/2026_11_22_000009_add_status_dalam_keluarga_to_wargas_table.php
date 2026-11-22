<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('wargas') && ! Schema::hasColumn('wargas', 'status_dalam_keluarga')) {
            Schema::table('wargas', function (Blueprint $table) {
                $table->enum('status_dalam_keluarga', ['kepala_keluarga', 'istri', 'anak', 'lainnya'])
                    ->default('kepala_keluarga')
                    ->after('no_kk');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('wargas') && Schema::hasColumn('wargas', 'status_dalam_keluarga')) {
            Schema::table('wargas', function (Blueprint $table) {
                $table->dropColumn('status_dalam_keluarga');
            });
        }
    }
};
