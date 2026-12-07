<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jam masuk diatur per shift, bukan per karyawan, supaya mengubah jam shift
 * pagi tidak perlu menyentuh satu-satu akunnya.
 *
 * Kolom shift_start dan late_tolerance_minutes di users dibuang: dua cara
 * mengatur hal yang sama hanya bikin bingung. Kalau ada yang jam masuknya
 * memang beda, bikin shift baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table): void {
            $table->id();
            $table->string('nama')->unique();
            $table->time('jam_masuk');

            /** Menit kelonggaran sebelum dihitung telat. */
            $table->unsignedSmallInteger('toleransi_menit')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();

        DB::table('shifts')->insert([
            ['nama' => 'Pagi', 'jam_masuk' => '09:00:00', 'toleransi_menit' => 10, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['nama' => 'Siang', 'jam_masuk' => '15:00:00', 'toleransi_menit' => 10, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'shift_id')) {
                $table->foreignId('shift_id')->nullable()->after('role')->constrained()->nullOnDelete();
            }
        });

        // Karyawan yang sudah ada diarahkan ke shift yang jam masuknya paling
        // dekat, supaya tidak ada yang kehilangan jadwal saat kolom lamanya
        // dibuang.
        if (Schema::hasColumn('users', 'shift_start')) {
            $shifts = DB::table('shifts')->get(['id', 'jam_masuk']);

            foreach (DB::table('users')->whereNotNull('shift_start')->get(['id', 'shift_start']) as $user) {
                $nearest = $shifts
                    ->sortBy(fn ($shift) => abs(
                        strtotime('1970-01-01 '.$shift->jam_masuk) - strtotime('1970-01-01 '.$user->shift_start)
                    ))
                    ->first();

                if ($nearest !== null) {
                    DB::table('users')->where('id', $user->id)->update(['shift_id' => $nearest->id]);
                }
            }
        }

        Schema::table('users', function (Blueprint $table): void {
            foreach (['shift_start', 'late_tolerance_minutes'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'shift_start')) {
                $table->time('shift_start')->nullable();
            }

            if (! Schema::hasColumn('users', 'late_tolerance_minutes')) {
                $table->unsignedSmallInteger('late_tolerance_minutes')->default(0);
            }
        });

        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'shift_id')) {
                $table->dropConstrainedForeignId('shift_id');
            }
        });

        Schema::dropIfExists('shifts');
    }
};
