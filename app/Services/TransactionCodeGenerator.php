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
