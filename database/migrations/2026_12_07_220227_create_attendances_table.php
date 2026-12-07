<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Satu baris = satu sesi kerja. Clock in membuat baris, clock out mengisi
 * kolom keluarnya. Baris yang clock_out_at-nya masih kosong berarti karyawan
 * belum absen pulang.
 *
 * Koordinat disimpan apa adanya sebagai bukti, tanpa dihitung jaraknya ke
 * outlet. decimal(10,7) cukup untuk presisi sekitar satu sentimeter.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            /** Outlet saat absen dicatat, supaya riwayat tidak berubah kalau karyawan dipindah. */
            $table->string('outlet')->nullable();

            $table->timestamp('clock_in_at');
            $table->decimal('clock_in_lat', 10, 7)->nullable();
            $table->decimal('clock_in_lng', 10, 7)->nullable();
            $table->unsignedInteger('clock_in_accuracy')->nullable();

            $table->timestamp('clock_out_at')->nullable();
            $table->decimal('clock_out_lat', 10, 7)->nullable();
            $table->decimal('clock_out_lng', 10, 7)->nullable();
            $table->unsignedInteger('clock_out_accuracy')->nullable();

            /** Selisih menit terhadap shift_start, dihitung sekali saat clock in. */
            $table->unsignedSmallInteger('late_minutes')->nullable();

            $table->timestamps();

            $table->index(['user_id', 'clock_in_at']);
            $table->index('clock_in_at');
            $table->index('outlet');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
