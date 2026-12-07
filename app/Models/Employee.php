<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Employee extends Model
{
    /** @use HasFactory<\Database\Factories\EmployeeFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'outlet',
        'pin_hash',
        'shift_start',
        'late_tolerance_minutes',
        'is_active',
    ];

    protected $hidden = ['pin_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'late_tolerance_minutes' => 'integer',
        ];
    }

    /**
     * @return HasMany<Attendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /**
     * Sesi kerja yang belum ditutup dan masih masuk akal untuk ditutup sekarang.
     * Batas 16 jam supaya karyawan yang lupa absen pulang kemarin tidak membuat
     * absen masuk hari ini malah tercatat sebagai absen pulang kemarin.
     */
    public function openAttendance(?Carbon $now = null): ?Attendance
    {
        $now ??= Carbon::now();

        return $this->attendances()
            ->whereNull('clock_out_at')
            ->where('clock_in_at', '>=', $now->copy()->subHours(16))
            ->latest('clock_in_at')
            ->first();
    }

    /**
     * Menit keterlambatan terhadap shift_start, nol kalau masih dalam toleransi.
     * Null kalau jam masuknya memang belum diatur.
     */
    public function lateMinutesFor(Carbon $clockInAt): ?int
    {
        if ($this->shift_start === null) {
            return null;
        }

        [$hour, $minute] = array_map('intval', explode(':', (string) $this->shift_start));

        $expected = $clockInAt->copy()
            ->setTime($hour, $minute)
            ->addMinutes($this->late_tolerance_minutes);

        return $clockInAt->lessThanOrEqualTo($expected)
            ? 0
            : $expected->diffInMinutes($clockInAt);
    }
}
