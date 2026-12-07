<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Outlet extends Model
{
    /**
     * Peta nama ternormalisasi ke ejaan resmi, dipakai ulang dalam satu request
     * supaya pembandingan outlet tidak memanggil database berkali-kali.
     *
     * @var array<string, string>|null
     */
    private static ?array $canonicalMap = null;

    protected $fillable = ['nama', 'is_active'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * Nama outlet yang masih beroperasi, untuk dropdown dan validasi.
     *
     * @return array<int, string>
     */
    public static function activeNames(): array
    {
        return static::query()
            ->where('is_active', true)
            ->orderBy('nama')
            ->pluck('nama')
            ->all();
    }

    /**
     * Semua nama outlet termasuk yang sudah tutup, untuk membaca riwayat lama.
     *
     * @return array<int, string>
     */
    public static function allNames(): array
    {
        return static::query()->orderBy('nama')->pluck('nama')->all();
    }

    /**
     * Ejaan resmi sebuah outlet. Data lama menyimpan "Blok M" dan "Blok-M"
     * sebagai outlet yang sama, jadi pembandingan mengabaikan spasi, tanda
     * hubung, dan huruf besar-kecil. Mengembalikan null kalau tidak ada yang
     * cocok, supaya pemanggil bisa memutuskan sendiri.
     */
    public static function canonical(?string $nama): ?string
    {
        if ($nama === null || trim($nama) === '') {
            return null;
        }

        return static::canonicalMap()[static::normalize($nama)] ?? null;
    }

    /**
     * @return array<string, string>
     */
    private static function canonicalMap(): array
    {
        if (static::$canonicalMap === null) {
            static::$canonicalMap = [];

            foreach (static::allNames() as $known) {
                static::$canonicalMap[static::normalize($known)] = $known;
            }
        }

        return static::$canonicalMap;
    }

    /** Dipakai test dan seeder setelah tabel outlets berubah. */
    public static function forgetCanonicalMap(): void
    {
        static::$canonicalMap = null;
    }

    /** Apakah dua nama outlet menunjuk ke outlet yang sama. */
    public static function sameOutlet(?string $a, ?string $b): bool
    {
        if ($a === null || $b === null) {
            return false;
        }

        return static::normalize($a) === static::normalize($b);
    }

    private static function normalize(string $nama): string
    {
        return strtolower((string) preg_replace('/[^a-z0-9]/i', '', $nama));
    }
}
