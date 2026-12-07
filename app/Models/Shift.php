<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Jam masuk karyawan. Dibuat dua lewat migration, Pagi dan Siang, dan jamnya
 * bisa diubah dari dashboard absensi tanpa menyentuh akun karyawannya.
 *
 * Shift tidak menempel di akun: karyawan memilihnya sendiri setiap kali absen
 * masuk, dan pilihannya disimpan di sesi absen itu.
 */
class Shift extends Model
{
    protected $fillable = ['nama', 'jam_masuk', 'toleransi_menit', 'is_active'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'toleransi_menit' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Attendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /** Jam masuk tanpa detik, untuk ditampilkan dan diisi ke input time. */
    public function jamMasukSingkat(): string
    {
        return substr((string) $this->jam_masuk, 0, 5);
    }

    /** Label siap pakai, misal "Pagi (09:00)". */
    public function label(): string
    {
        return "{$this->nama} ({$this->jamMasukSingkat()})";
    }

    /**
     * Menit keterlambatan sebuah absen masuk terhadap shift ini. Nol kalau
     * masih dalam toleransi.
     */
    public function lateMinutesFor(CarbonInterface $clockInAt): int
    {
        [$hour, $minute] = array_map('intval', explode(':', (string) $this->jam_masuk));

        $batas = $clockInAt->copy()
            ->setTime($hour, $minute)
            ->addMinutes($this->toleransi_menit);

        return $clockInAt->lessThanOrEqualTo($batas)
            ? 0
            : (int) $batas->diffInMinutes($clockInAt);
    }

    /**
     * Shift yang masih dipakai, diurutkan dari yang paling pagi.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, self>
     */
    public static function aktif()
    {
        return static::query()
            ->where('is_active', true)
            ->orderBy('jam_masuk')
            ->get();
    }
}
