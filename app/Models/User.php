<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $guarded = [];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /** Peran khusus karyawan yang hanya boleh mengakses halaman absen. */
    public const ROLE_KARYAWAN = 'karyawan';

    public function isKaryawan(): bool
    {
        return $this->role === self::ROLE_KARYAWAN;
    }

    /**
     * Akun kasir: terikat ke satu outlet dan boleh membuka produk serta
     * penjualan. Nilai 'admin'/'superadmin'/'marketing' di kolom outlet adalah
     * peran, bukan outlet, jadi bukan kasir.
     */
    public function isKasir(): bool
    {
        return ! $this->isKaryawan()
            && ! in_array($this->outlet, ['admin', 'superadmin', 'marketing'], true)
            && ! empty($this->outlet);
    }

    /**
     * @return HasMany<Attendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /**
     * Shift kerja karyawan. Null berarti jam masuknya belum diatur, dan absen
     * masuknya tidak dihitung telat.
     *
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * Sesi kerja yang belum ditutup dan masih masuk akal ditutup sekarang.
     * Batas 16 jam supaya karyawan yang lupa absen pulang kemarin tidak membuat
     * absen masuk hari ini malah tercatat sebagai absen pulang kemarin.
     */
    public function openAttendance(?CarbonInterface $now = null): ?Attendance
    {
        $now ??= Carbon::now();

        return $this->attendances()
            ->whereNull('clock_out_at')
            ->where('clock_in_at', '>=', $now->copy()->subHours(16))
            ->latest('clock_in_at')
            ->first();
    }

    /**
     * Menit keterlambatan terhadap jam masuk shift-nya, nol kalau masih dalam
     * toleransi. Null kalau karyawannya belum dikasih shift.
     */
    public function lateMinutesFor(CarbonInterface $clockInAt): ?int
    {
        return $this->shift?->lateMinutesFor($clockInAt);
    }
}
