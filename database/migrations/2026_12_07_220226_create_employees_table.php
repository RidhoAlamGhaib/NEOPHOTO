<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daftar karyawan yang wajib absen. Terpisah dari `users` supaya staf yang
 * tidak pernah membuka kasir (cleaning, teknisi, freelance) tetap bisa absen.
 * Mereka tidak punya akun login, jadi identitasnya dibuktikan lewat PIN.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('outlet');
            $table->string('pin_hash');
            $table->time('shift_start')->nullable();
            $table->unsignedSmallInteger('late_tolerance_minutes')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['outlet', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
