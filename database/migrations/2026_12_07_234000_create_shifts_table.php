<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jam masuk diatur per shift, bukan per karyawan, supaya mengubah jam shift
 * pagi tidak perlu menyentuh satu-satu akunnya.
 *
 * Shift menempel di sesi absennya, bukan di akun: karyawan yang sama bisa
 * masuk pagi hari ini dan siang besok, dan dia sendiri yang memilih saat
 * absen masuk. Menyimpannya di attendances juga berarti riwayat lama tetap
 * benar kalau jam shift diubah atau shift-nya dihapus.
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

        Schema::table('attendances', function (Blueprint $table): void {
            if (! Schema::hasColumn('attendances', 'shift_id')) {
                $table->foreignId('shift_id')->nullable()->after('outlet')->constrained()->nullOnDelete();
            }
        });

        $this->backfillExistingAttendances();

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

        Schema::table('attendances', function (Blueprint $table): void {
            if (Schema::hasColumn('attendances', 'shift_id')) {
                $table->dropConstrainedForeignId('shift_id');
            }
        });

        Schema::dropIfExists('shifts');
    }

    /**
     * Absen yang sudah tercatat diberi shift yang jam masuknya paling dekat
     * dengan jadwal lama karyawannya, supaya rekap lama tidak jadi kosong
     * setelah kolom shift_start dibuang.
     */
    private function backfillExistingAttendances(): void
    {
        if (! Schema::hasColumn('users', 'shift_start')) {
            return;
        }

        $shifts = DB::table('shifts')->get(['id', 'jam_masuk']);

        if ($shifts->isEmpty()) {
            return;
        }

        $users = DB::table('users')->whereNotNull('shift_start')->get(['id', 'shift_start']);

        foreach ($users as $user) {
            $nearest = $shifts
                ->sortBy(fn ($shift): int => abs(
                    strtotime('1970-01-01 '.$shift->jam_masuk) - strtotime('1970-01-01 '.$user->shift_start)
                ))
                ->first();

            if ($nearest !== null) {
                DB::table('attendances')->where('user_id', $user->id)->update(['shift_id' => $nearest->id]);
            }
        }
    }
};
