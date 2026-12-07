<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Karyawan absen dengan akun sendiri, jadi `role` memisahkan mereka dari akun
 * kasir dan admin. Kolom `outlet` yang sudah ada tetap dipakai untuk mengikat
 * karyawan ke outlet, nilainya mengacu ke outlets.nama.
 *
 * Kode lama membaca `outlet` sebagai peran ('admin', 'superadmin',
 * 'marketing'), jadi kolom itu sengaja tidak diubah supaya tidak ada yang
 * patah. `role` hanya menambah penanda baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'role')) {
                $table->string('role')->nullable()->after('outlet');
            }

            if (! Schema::hasColumn('users', 'shift_start')) {
                $table->time('shift_start')->nullable()->after('role');
            }

            if (! Schema::hasColumn('users', 'late_tolerance_minutes')) {
                $table->unsignedSmallInteger('late_tolerance_minutes')->default(0)->after('shift_start');
            }

            // Karyawan yang berhenti dinonaktifkan, bukan dihapus, supaya
            // riwayat absennya tetap bisa diunduh.
            if (! Schema::hasColumn('users', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('late_tolerance_minutes');
            }
        });

        if (! $this->hasRoleIndex()) {
            Schema::table('users', function (Blueprint $table): void {
                $table->index('role', 'users_role_index');
            });
        }
    }

    public function down(): void
    {
        if ($this->hasRoleIndex()) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropIndex('users_role_index');
            });
        }

        Schema::table('users', function (Blueprint $table): void {
            foreach (['role', 'shift_start', 'late_tolerance_minutes', 'is_active'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

    private function hasRoleIndex(): bool
    {
        foreach (Schema::getIndexes('users') as $index) {
            if ($index['name'] === 'users_role_index') {
                return true;
            }
        }

        return false;
    }
};
