<?php

namespace App\Services;

use App\Models\OrderItem;

/**
 * Kode transaksi 9 digit yang dibikin sendiri di website, bukan dari
 * generate server. Booth memvalidasi lewat order_items.code, jadi kode
 * harus unik terhadap kolom itu.
 */
class TransactionCodeGenerator
{
    /** Sentinel buat item printType 111 (gratis), bukan kode cetak beneran. */
    public const FREE_CODE = '000000000';

    private const MAX_ATTEMPTS = 25;

    /**
     * Satu kode unik terhadap order_items.code dan terhadap $issued, yaitu
     * kode lain di batch yang sama yang belum sempat tersimpan.
     *
     * @param  array<int, string>  $issued
     */
    public function generate(array $issued = []): ?string
    {
        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            $code = str_pad((string) random_int(1, 999999999), 9, '0', STR_PAD_LEFT);

            if ($code === self::FREE_CODE || in_array($code, $issued, true)) {
                continue;
            }

            if (! OrderItem::where('code', $code)->exists()) {
                return $code;
            }
        }

        return null;
    }

    /**
     * Banyak kode sekaligus (Bulk Kode, sampai ribuan): dicek ke order_items.code per
     * 1000 kode, bukan satu query per kode. Kode yang bentrok diganti lalu dicek lagi.
     * Tidak pernah diawali 0, supaya tetap utuh waktu dibuka di Excel.
     *
     * @return array<int, string>|null null kalau tetap bentrok setelah MAX_ATTEMPTS putaran
     */
    public function generateBulk(int $count): ?array
    {
        $codes = [];
        for ($round = 0; $round < self::MAX_ATTEMPTS && count($codes) < $count; $round++) {
            $fresh = [];
            while (count($codes) + count($fresh) < $count) {
                // Never a leading 0: these go out in spreadsheets, and Excel drops it.
                $code = (string) random_int(100000000, 999999999);
                if ($code !== self::FREE_CODE && ! isset($codes[$code]) && ! isset($fresh[$code])) {
                    $fresh[$code] = true;
                }
            }
            foreach (array_chunk(array_keys($fresh), 1000) as $chunk) {
                $chunk = array_map('strval', $chunk);
                $taken = OrderItem::whereIn('code', $chunk)->pluck('code')->map(fn ($c): string => (string) $c)->all();
                foreach (array_diff($chunk, $taken) as $code) {
                    $codes[$code] = true;
                }
            }
        }

        return count($codes) === $count ? array_map('strval', array_keys($codes)) : null;
    }

    /**
     * Sekumpulan kode unik, saling beda satu sama lain.
     *
     * @return array<int, string>|null null kalau ada satu pun yang gagal
     */
    public function generateMany(int $count): ?array
    {
        $codes = [];

        for ($i = 0; $i < $count; $i++) {
            $code = $this->generate($codes);

            if ($code === null) {
                return null;
            }

            $codes[] = $code;
        }

        return $codes;
    }
}
