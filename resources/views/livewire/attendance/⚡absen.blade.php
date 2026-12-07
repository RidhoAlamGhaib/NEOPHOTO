<?php

use App\Models\Attendance;
use App\Models\Employee;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Validate;
use Livewire\Component;

new class extends Component
{
    /** Batas percobaan PIN per karyawan sebelum dikunci sementara. */
    private const MAX_PIN_ATTEMPTS = 5;

    private const LOCKOUT_SECONDS = 900;

    public string $outlet = '';

    public ?int $employeeId = null;

    #[Validate('required|digits:6')]
    public string $pin = '';

    public ?float $lat = null;

    public ?float $lng = null;

    public ?int $accuracy = null;

    public string $geoStatus = 'pending';

    public string $resultMessage = '';

    public string $resultKind = '';

    /** @return array<int, string> */
    public function outlets(): array
    {
        return Employee::query()
            ->where('is_active', true)
            ->distinct()
            ->orderBy('outlet')
            ->pluck('outlet')
            ->all();
    }

    /** @return \Illuminate\Support\Collection<int, Employee> */
    public function employees()
    {
        if ($this->outlet === '') {
            return collect();
        }

        return Employee::query()
            ->where('is_active', true)
            ->where('outlet', $this->outlet)
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function updatedOutlet(): void
    {
        $this->employeeId = null;
        $this->reset('resultMessage', 'resultKind');
    }

    /** Dipanggil dari JS setelah browser memberi izin lokasi. */
    public function setPosition(float $lat, float $lng, ?int $accuracy = null): void
    {
        $this->lat = $lat;
        $this->lng = $lng;
        $this->accuracy = $accuracy;
        $this->geoStatus = 'ready';
    }

    public function setGeoDenied(): void
    {
        $this->geoStatus = 'denied';
    }

    public function submit(): void
    {
        $this->validate([
            'employeeId' => ['required', 'integer'],
            'pin' => ['required', 'digits:6'],
        ], [], [
            'employeeId' => 'nama karyawan',
            'pin' => 'PIN',
        ]);

        $employee = Employee::query()
            ->where('is_active', true)
            ->find($this->employeeId);

        if (! $employee) {
            $this->fail('Karyawan tidak ditemukan atau sudah nonaktif.');

            return;
        }

        $throttleKey = 'absen-pin:' . $employee->id;

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_PIN_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($throttleKey) / 60);
            $this->fail("Terlalu banyak percobaan. Coba lagi dalam {$minutes} menit.");

            return;
        }

        if (! Hash::check($this->pin, $employee->pin_hash)) {
            RateLimiter::hit($throttleKey, self::LOCKOUT_SECONDS);
            $this->fail('PIN salah.');

            return;
        }

        RateLimiter::clear($throttleKey);

        $now = Carbon::now();
        $open = $employee->openAttendance($now);

        if ($open) {
            $open->update([
                'clock_out_at' => $now,
                'clock_out_lat' => $this->lat,
                'clock_out_lng' => $this->lng,
                'clock_out_accuracy' => $this->accuracy,
            ]);

            $worked = $open->fresh()->workedMinutes() ?? 0;
            $hours = intdiv($worked, 60);
            $minutes = $worked % 60;

            $this->succeed(
                "Absen pulang tercatat {$now->format('H:i')}. Lama kerja {$hours} jam {$minutes} menit."
            );

            return;
        }

        Attendance::create([
            'employee_id' => $employee->id,
            'clock_in_at' => $now,
            'clock_in_lat' => $this->lat,
            'clock_in_lng' => $this->lng,
            'clock_in_accuracy' => $this->accuracy,
            'late_minutes' => $employee->lateMinutesFor($now),
        ]);

        $this->succeed("Absen masuk tercatat {$now->format('H:i')}. Selamat bekerja!");
    }

    private function succeed(string $message): void
    {
        $this->resultKind = 'success';
        $this->resultMessage = $message;
        $this->reset('pin', 'employeeId');
    }

    private function fail(string $message): void
    {
        $this->resultKind = 'error';
        $this->resultMessage = $message;
        $this->reset('pin');
    }
}; ?>

<div class="absen-wrap">
    <style>
        .absen-wrap{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px 16px;
            background:linear-gradient(160deg,#fff4f9 0%,#eef2ff 100%);font-family:system-ui,-apple-system,"Segoe UI",sans-serif}
        .absen-card{width:100%;max-width:420px;background:#fff;border-radius:18px;padding:28px 24px;
            box-shadow:0 12px 40px rgba(76,29,94,.12)}
        .absen-title{margin:0 0 4px;font-size:22px;font-weight:700;color:#2b1b3d}
        .absen-sub{margin:0 0 22px;font-size:14px;color:#6b6480}
        .absen-field{margin-bottom:16px}
        .absen-label{display:block;margin-bottom:6px;font-size:13px;font-weight:600;color:#453a5c}
        .absen-input{width:100%;padding:12px 14px;border:1px solid #ded7ea;border-radius:10px;font-size:16px;
            background:#fdfcff;color:#2b1b3d}
        .absen-input:focus{outline:none;border-color:#8b5cf6;box-shadow:0 0 0 3px rgba(139,92,246,.15)}
        .absen-pin{letter-spacing:.5em;text-align:center;font-size:22px;font-weight:600}
        .absen-btn{width:100%;padding:14px;border:0;border-radius:10px;background:#7c3aed;color:#fff;
            font-size:16px;font-weight:600;cursor:pointer}
        .absen-btn:disabled{background:#c4b5e8;cursor:not-allowed}
        .absen-note{margin-top:14px;font-size:12px;text-align:center;color:#8a81a0}
        .absen-alert{padding:12px 14px;border-radius:10px;font-size:14px;margin-bottom:18px;line-height:1.45}
        .absen-ok{background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0}
        .absen-bad{background:#fef2f2;color:#991b1b;border:1px solid #fecaca}
        .absen-geo{display:flex;align-items:center;gap:8px;font-size:12px;margin-bottom:18px;color:#6b6480}
        .absen-dot{width:8px;height:8px;border-radius:50%;flex:none}
        .dot-wait{background:#f59e0b}.dot-ok{background:#10b981}.dot-off{background:#ef4444}
        .absen-err{color:#b91c1c;font-size:12px;margin-top:5px}
    </style>

    <div class="absen-card">
        <h1 class="absen-title">Absensi Karyawan</h1>
        <p class="absen-sub">NEO PHOTO &middot; {{ now()->translatedFormat('l, d F Y') }}</p>

        @if ($resultMessage)
            <div class="absen-alert {{ $resultKind === 'success' ? 'absen-ok' : 'absen-bad' }}">
                {{ $resultMessage }}
            </div>
        @endif

        <div class="absen-geo">
            <span class="absen-dot {{ $geoStatus === 'ready' ? 'dot-ok' : ($geoStatus === 'denied' ? 'dot-off' : 'dot-wait') }}"></span>
            @if ($geoStatus === 'ready')
                <span>Lokasi terdeteksi{{ $accuracy ? " (akurasi ±{$accuracy} m)" : '' }}</span>
            @elseif ($geoStatus === 'denied')
                <span>Lokasi tidak diizinkan &mdash; absen tetap bisa, tapi tanpa titik lokasi</span>
            @else
                <span>Mendeteksi lokasi&hellip;</span>
            @endif
        </div>

        <div class="absen-field">
            <label class="absen-label" for="outlet">Outlet</label>
            <select id="outlet" class="absen-input" wire:model.live="outlet">
                <option value="">— Pilih outlet —</option>
                @foreach ($this->outlets() as $name)
                    <option value="{{ $name }}">{{ $name }}</option>
                @endforeach
            </select>
        </div>

        <div class="absen-field">
            <label class="absen-label" for="employee">Nama</label>
            <select id="employee" class="absen-input" wire:model="employeeId" @disabled($outlet === '')>
                <option value="">— Pilih nama —</option>
                @foreach ($this->employees() as $employee)
                    <option value="{{ $employee->id }}">{{ $employee->name }}</option>
                @endforeach
            </select>
            @error('employeeId') <div class="absen-err">{{ $message }}</div> @enderror
        </div>

        <div class="absen-field">
            <label class="absen-label" for="pin">PIN</label>
            <input id="pin" type="password" inputmode="numeric" maxlength="6" autocomplete="off"
                   class="absen-input absen-pin" placeholder="······" wire:model="pin">
            @error('pin') <div class="absen-err">{{ $message }}</div> @enderror
        </div>

        <button class="absen-btn" wire:click="submit" wire:loading.attr="disabled">
            <span wire:loading.remove wire:target="submit">Absen Masuk / Pulang</span>
            <span wire:loading wire:target="submit">Menyimpan&hellip;</span>
        </button>

        <p class="absen-note">Tekan sekali untuk masuk, tekan lagi saat pulang.</p>
    </div>

    <script>
        document.addEventListener('livewire:initialized', () => {
            if (!navigator.geolocation) {
                @this.call('setGeoDenied');
                return;
            }

            navigator.geolocation.getCurrentPosition(
                (pos) => @this.call(
                    'setPosition',
                    pos.coords.latitude,
                    pos.coords.longitude,
                    pos.coords.accuracy ? Math.round(pos.coords.accuracy) : null,
                ),
                () => @this.call('setGeoDenied'),
                { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 },
            );
        });
    </script>
</div>
