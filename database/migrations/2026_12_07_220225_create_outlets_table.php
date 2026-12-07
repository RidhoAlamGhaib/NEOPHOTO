<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Daftar outlet resmi. `nama` ditulis persis seperti nilai yang sudah dipakai
 * di users.outlet dan orders.outlet supaya riwayat lama tetap nyambung.
 *
 * Outlet yang sudah tidak beroperasi ditandai is_active = 0, bukan dihapus,
 * supaya laporan dan filter lama masih bisa membaca baris-barisnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outlets', function (Blueprint $table): void {
            $table->id();
            $table->string('nama')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();

        DB::table('outlets')->insert([
            ['nama' => 'Blok-M', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['nama' => 'Gandaria City', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['nama' => 'Neo Soho', 'is_active' => false, 'created_at' => $now, 'updated_at' => $now],
            ['nama' => 'Kota Kasablanka', 'is_active' => false, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('outlets');
    }
};
