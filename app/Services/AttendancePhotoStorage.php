<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Menyimpan selfie absen ke disk privat. Foto dikompres di HP sebelum
 * dikirim, jadi yang sampai ke sini sudah berupa JPEG kecil.
 *
 * Disk 'local' dipakai, bukan 'public', supaya foto tidak bisa dibuka lewat
 * URL tanpa login.
 */
class AttendancePhotoStorage
{
    /** Batas aman: foto 640px hasil kompresi jauh di bawah ini. */
    private const MAX_BYTES = 2 * 1024 * 1024;

    private const DISK = 'local';

    /**
     * Terima data URL dari kamera dan kembalikan path relatifnya.
     *
     * @throws RuntimeException kalau isinya bukan JPEG atau kebesaran
     */
    public function store(string $dataUrl, int $userId, string $which, ?Carbon $at = null): string
    {
        $binary = $this->decode($dataUrl);
        $at ??= Carbon::now();

        $path = sprintf(
            'absen/%s/%s-%s-%s.jpg',
            $at->format('Y/m'),
            $at->format('Ymd-His'),
            $userId,
            Str::lower(Str::random(6)),
        );

        // Nama file sengaja tidak memakai nama karyawan: path ini ikut masuk
        // ke Drive dan CSV, jadi lebih baik tidak membawa data pribadi.
        Storage::disk(self::DISK)->put($path, $binary);

        return $path;
    }

    public function contents(string $path): ?string
    {
        $disk = Storage::disk(self::DISK);

        return $disk->exists($path) ? $disk->get($path) : null;
    }

    public function exists(string $path): bool
    {
        return Storage::disk(self::DISK)->exists($path);
    }

    public function delete(string $path): void
    {
        Storage::disk(self::DISK)->delete($path);
    }

    private function decode(string $dataUrl): string
    {
        if (! preg_match('#^data:image/(jpeg|jpg);base64,#', $dataUrl, $matches)) {
            throw new RuntimeException('Foto harus berupa JPEG dari kamera.');
        }

        $binary = base64_decode(substr($dataUrl, strlen($matches[0])), true);

        if ($binary === false || $binary === '') {
            throw new RuntimeException('Foto gagal dibaca, coba ambil ulang.');
        }

        if (strlen($binary) > self::MAX_BYTES) {
            throw new RuntimeException('Foto terlalu besar, coba ambil ulang.');
        }

        // Cek isi berkasnya, bukan cuma label data URL-nya.
        $info = @getimagesizefromstring($binary);

        if ($info === false || ($info[2] ?? null) !== IMAGETYPE_JPEG) {
            throw new RuntimeException('Foto harus berupa JPEG dari kamera.');
        }

        return $binary;
    }
}
