<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    /** @use HasFactory<\Database\Factories\AttendanceFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'outlet',
        'shift_id',
        'clock_in_at',
        'clock_in_lat',
        'clock_in_lng',
        'clock_in_accuracy',
        'clock_in_photo_path',
        'break_out_at',
        'break_out_lat',
        'break_out_lng',
        'break_out_accuracy',
        'break_out_photo_path',
        'break_in_at',
        'break_in_lat',
        'break_in_lng',
        'break_in_accuracy',
        'break_in_photo_path',
        'clock_out_at',
        'clock_out_lat',
        'clock_out_lng',
        'clock_out_accuracy',
        'clock_out_photo_path',
        'clock_out_note',
        'late_minutes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'clock_in_at' => 'datetime',
            'break_out_at' => 'datetime',
            'break_in_at' => 'datetime',
            'clock_out_at' => 'datetime',
            'clock_in_accuracy' => 'integer',
            'break_out_accuracy' => 'integer',
            'break_in_accuracy' => 'integer',
            'clock_out_accuracy' => 'integer',
            'late_minutes' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Shift yang dipilih karyawan saat absen masuk. Null untuk absen lama
     * yang tercatat sebelum shift dipakai, atau kalau shift-nya sudah dihapus.
     *
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /** Nama shift siap tampil, misal "Pagi". */
    public function shiftName(): string
    {
        return $this->shift?->nama ?? '—';
    }

    /** Lama kerja dalam menit, null selama belum absen pulang. */
    public function workedMinutes(): ?int
    {
        if ($this->clock_out_at === null) {
            return null;
        }

        return (int) $this->clock_in_at->diffInMinutes($this->clock_out_at);
    }

    /** Path selfie di disk privat, kosong kalau sesi itu belum ada fotonya. */
    public function photoPath(string $which = 'in'): ?string
    {
        return match ($which) {
            'break_out' => $this->break_out_photo_path,
            'break_in' => $this->break_in_photo_path,
            'out' => $this->clock_out_photo_path,
            default => $this->clock_in_photo_path,
        };
    }

    public function hasPhoto(string $which = 'in'): bool
    {
        return ! empty($this->photoPath($which));
    }

    public function photoUrl(string $which = 'in'): ?string
    {
        $path = $this->photoPath($which);

        if ($path === null) {
            return null;
        }

        return route('attendance.photo', [$this, $which]).'?v='.hash('sha256', $path);
    }

    /** Link peta untuk mengecek lokasi absen, kosong kalau GPS tidak terkirim. */
    public function mapsUrl(string $which = 'in'): ?string
    {
        $lat = match ($which) {
            'break_out' => $this->break_out_lat,
            'break_in' => $this->break_in_lat,
            'out' => $this->clock_out_lat,
            default => $this->clock_in_lat,
        };
        $lng = match ($which) {
            'break_out' => $this->break_out_lng,
            'break_in' => $this->break_in_lng,
            'out' => $this->clock_out_lng,
            default => $this->clock_in_lng,
        };

        if ($lat === null || $lng === null) {
            return null;
        }

        return "https://www.google.com/maps?q={$lat},{$lng}";
    }
}
