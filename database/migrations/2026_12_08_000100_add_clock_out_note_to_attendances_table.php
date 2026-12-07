<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan bebas yang diisi karyawan saat absen pulang, misal "AC rusak" atau
 * "lembur bantu event". Opsional, dan hanya ada di sisi pulang: saat masuk
 * belum ada yang bisa dilaporkan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table): void {
            if (! Schema::hasColumn('attendances', 'clock_out_note')) {
                $table->string('clock_out_note', 500)->nullable()->after('clock_out_photo_path');
            }
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table): void {
            if (Schema::hasColumn('attendances', 'clock_out_note')) {
                $table->dropColumn('clock_out_note');
            }
        });
    }
};
