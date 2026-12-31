<?php

namespace App\Services;

use App\Exceptions\AttendancePhotoException;
use App\Models\Attendance;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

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
     * @throws AttendancePhotoException kalau foto tidak valid atau gagal disimpan
     */
    public function store(
        string $dataUrl,
        int $userId,
        string $which,
        ?CarbonInterface $at = null,
        ?Attendance $attendance = null,
    ): string {
        $binary = $this->decode($dataUrl);
        $at ??= Carbon::now();
        $stage = match ($which) {
            'in' => 'clock-in',
            'break_out' => 'break-out',
            'break_in' => 'break-in',
            'out' => 'clock-out',
            default => throw new AttendancePhotoException('Jenis foto absen tidak valid.'),
        };
        $directory = $this->shiftDirectory($userId, $at, $attendance);

        $path = sprintf(
            '%s/%s-%s.jpg',
            $directory,
            $stage,
            Str::lower(Str::random(10)),
        );

        if (! Storage::disk(self::DISK)->put($path, $binary)) {
            throw new AttendancePhotoException('Foto gagal disimpan, coba ambil ulang.');
        }

        return $path;
    }

    public function replace(Attendance $attendance, string $which, string $dataUrl): void
    {
        $column = match ($which) {
            'in' => 'clock_in_photo_path',
            'break_out' => 'break_out_photo_path',
            'break_in' => 'break_in_photo_path',
            'out' => 'clock_out_photo_path',
            default => throw new AttendancePhotoException('Jenis foto absen tidak valid.'),
        };
        $newPath = $this->store(
            $dataUrl,
            (int) $attendance->user_id,
            $which,
            $attendance->clock_in_at,
            $attendance,
        );
        $previousPath = $attendance->{$column};
        $disk = Storage::disk(self::DISK);

        try {
            $attendance->{$column} = $newPath;
            $attendance->saveOrFail();
        } catch (Throwable $exception) {
            if (! $disk->delete($newPath)) {
                Log::warning('Failed to clean up an unlinked attendance photo.', [
                    'attendance_id' => $attendance->getKey(),
                    'path' => $newPath,
                ]);
            }

            throw $exception;
        }

        if (
            is_string($previousPath)
            && str_starts_with($previousPath, 'absen/')
            && $previousPath !== $newPath
            && $disk->exists($previousPath)
            && ! $disk->delete($previousPath)
        ) {
            Log::warning('Failed to remove a replaced attendance photo.', [
                'attendance_id' => $attendance->getKey(),
                'path' => $previousPath,
            ]);
        }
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
            throw new AttendancePhotoException('Foto harus berupa JPEG dari kamera.');
        }

        $binary = base64_decode(substr($dataUrl, strlen($matches[0])), true);

        if ($binary === false || $binary === '') {
            throw new AttendancePhotoException('Foto gagal dibaca, coba ambil ulang.');
        }

        if (strlen($binary) > self::MAX_BYTES) {
            throw new AttendancePhotoException('Foto terlalu besar, coba ambil ulang.');
        }

        // Cek isi berkasnya, bukan cuma label data URL-nya.
        $info = @getimagesizefromstring($binary);

        if ($info === false || ($info[2] ?? null) !== IMAGETYPE_JPEG) {
            throw new AttendancePhotoException('Foto harus berupa JPEG dari kamera.');
        }

        return $binary;
    }

    private function shiftDirectory(int $userId, CarbonInterface $at, ?Attendance $attendance): string
    {
        if ($attendance === null) {
            return sprintf(
                'absen/%d/shift-%s-%s',
                $userId,
                $at->format('Ymd-His'),
                Str::lower(Str::random(8)),
            );
        }

        if ((int) $attendance->user_id !== $userId) {
            throw new AttendancePhotoException('Foto absen tidak dapat diubah.');
        }

        $clockInPath = $attendance->clock_in_photo_path;

        if (is_string($clockInPath) && $clockInPath !== '') {
            $directory = dirname($clockInPath);
            $prefix = sprintf('absen/%d/shift-', $userId);

            if (str_starts_with($directory, $prefix)) {
                return $directory;
            }
        }

        return sprintf('absen/%d/shift-%d', $userId, $attendance->getKey());
    }
}
