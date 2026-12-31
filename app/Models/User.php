<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Services\DashboardAccess;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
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

    /**
     * Peran HRD, disimpan di kolom outlet seperti peran lainnya. HRD hanya
     * mengurus absensi: kelola akun karyawan, jam shift, dan pantau kehadiran.
     * Produk dan penjualan bukan urusannya.
     */
    public const OUTLET_HRD = 'hrd';

    /** Akun yang hanya boleh membuka section generator kode manual. */
    public const OUTLET_KEY_GENERATOR = 'key-generator';

    /**
     * Nilai kolom outlet yang sebenarnya peran, bukan lokasi outlet. Dipakai
     * untuk memisahkan akun kasir dari akun kantor.
     *
     * @var list<string>
     */
    public const ROLE_OUTLETS = ['admin', 'superadmin', 'marketing', self::OUTLET_HRD, self::OUTLET_KEY_GENERATOR];

    /**
     * Peran yang boleh membuka dashboard penjualan dan laporan toko.
     *
     * @var list<string>
     */
    public const ADMIN_OUTLETS = ['admin', 'superadmin', 'marketing'];

    /**
     * Peran yang boleh membuka dashboard absensi: admin dan HRD.
     *
     * @var list<string>
     */
    public const ABSENSI_OUTLETS = ['admin', 'superadmin', 'marketing', self::OUTLET_HRD];

    public function isKaryawan(): bool
    {
        return $this->role === self::ROLE_KARYAWAN;
    }

    /**
     * Akun kasir: terikat ke satu outlet dan boleh membuka produk serta
     * penjualan. Nilai di self::ROLE_OUTLETS adalah peran, bukan outlet, jadi
     * bukan kasir.
     */
    public function isKasir(): bool
    {
        return ! $this->isKaryawan()
            && ! in_array($this->outlet, self::ROLE_OUTLETS, true)
            && ! empty($this->outlet);
    }

    /** Akun HRD: cuma pegang absensi, bukan produk atau penjualan. */
    public function isHrd(): bool
    {
        return ! $this->isKaryawan() && $this->outlet === self::OUTLET_HRD;
    }

    public function isKeyGenerator(): bool
    {
        return ! $this->isKaryawan() && $this->outlet === self::OUTLET_KEY_GENERATOR;
    }

    /** Boleh membuka dashboard absensi: diatur di "Hak Akses Dashboard" (awalnya admin, superadmin, marketing, HRD). */
    public function canManageAbsensi(): bool
    {
        return $this->canSee('absensi');
    }

    public function isSuperadmin(): bool
    {
        return ! $this->isKaryawan() && $this->outlet === 'superadmin';
    }

    /**
     * Akun orang kantor (admin, superadmin, marketing, HRD, key generator): bukan kasir
     * outlet dan bukan karyawan absen. Akun yang dinonaktifkan tidak dihitung.
     */
    public function isOffice(): bool
    {
        return ! $this->isKaryawan()
            && in_array($this->outlet, self::ROLE_OUTLETS, true)
            && $this->is_active !== false;
    }

    /**
     * Boleh melihat bagian dashboard ini? Lihat App\Services\DashboardAccess::SECTIONS.
     */
    public function canSee(string $section): bool
    {
        return app(DashboardAccess::class)->allows($this, $section);
    }

    /**
     * @return HasMany<Attendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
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
}
