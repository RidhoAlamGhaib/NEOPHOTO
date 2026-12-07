<?php

use App\Models\Attendance;
use App\Services\AttendancePhotoStorage;
use Illuminate\Support\Carbon;
use Livewire\Component;

new class extends Component
{
    public ?float $lat = null;

    public ?float $lng = null;

    public ?int $accuracy = null;

    public string $geoStatus = 'pending';

    public string $resultMessage = '';

    public string $resultKind = '';

    /** Selfie hasil kompresi di HP, berupa data URL JPEG. */
    public string $photo = '';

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

    public function setPhoto(string $dataUrl): void
    {
        $this->photo = $dataUrl;
        $this->resultMessage = '';
        $this->resultKind = '';
    }

    public function clearPhoto(): void
    {
        $this->photo = '';
    }

    /** Sesi yang sedang berjalan, menentukan tombol masuk atau pulang. */
    public function openSession(): ?Attendance
    {
        return auth()->user()?->openAttendance();
    }

    /**
     * Riwayat absen milik karyawan yang sedang login, 30 hari terakhir.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Attendance>
     */
    public function riwayat()
    {
        return auth()->user()
            ->attendances()
            ->where('clock_in_at', '>=', Carbon::now()->subDays(30))
            ->orderByDesc('clock_in_at')
            ->limit(31)
            ->get();
    }

    /**
     * Ringkasan bulan ini untuk karyawan sendiri.
     *
     * @return array{hari: int, jam: float, telat: int}
     */
    public function ringkasan(): array
    {
        $rows = auth()->user()
            ->attendances()
            ->where('clock_in_at', '>=', Carbon::now()->startOfMonth())
            ->get();

        $menit = $rows->sum(fn (Attendance $row): int => $row->workedMinutes() ?? 0);

        return [
            'hari' => $rows->count(),
            'jam' => round($menit / 60, 1),
            'telat' => (int) $rows->sum(fn (Attendance $row): int => (int) $row->late_minutes),
        ];
    }

    public function submit(AttendancePhotoStorage $photos): void
    {
        $user = auth()->user();

        if ($user === null || ! $user->isKaryawan()) {
            $this->resultKind = 'error';
            $this->resultMessage = 'Akun ini tidak terdaftar sebagai karyawan.';

            return;
        }

        if ($this->photo === '') {
            $this->resultKind = 'error';
            $this->resultMessage = 'Ambil foto dulu sebelum absen.';

            return;
        }

        $now = Carbon::now();
        $open = $user->openAttendance($now);
        $which = $open ? 'out' : 'in';

        // Foto disimpan lebih dulu: kalau gagal, tidak ada absen setengah jadi
        // yang tercatat tanpa bukti foto.
        try {
            $photoPath = $photos->store($this->photo, $user->id, $which, $now);
        } catch (RuntimeException $e) {
            $this->resultKind = 'error';
            $this->resultMessage = $e->getMessage();
            $this->photo = '';

            return;
        }

        if ($open) {
            $open->update([
                'clock_out_at' => $now,
                'clock_out_lat' => $this->lat,
                'clock_out_lng' => $this->lng,
                'clock_out_accuracy' => $this->accuracy,
                'clock_out_photo_path' => $photoPath,
            ]);

            $worked = $open->fresh()->workedMinutes() ?? 0;

            $this->photo = '';
            $this->resultKind = 'success';
            $this->resultMessage = sprintf(
                'Absen pulang tercatat %s. Lama kerja %d jam %d menit.',
                $now->format('H:i'),
                intdiv($worked, 60),
                $worked % 60,
            );

            return;
        }

        Attendance::create([
            'user_id' => $user->id,
            'outlet' => $user->outlet,
            'clock_in_at' => $now,
            'clock_in_lat' => $this->lat,
            'clock_in_lng' => $this->lng,
            'clock_in_accuracy' => $this->accuracy,
            'clock_in_photo_path' => $photoPath,
            'late_minutes' => $user->lateMinutesFor($now),
        ]);

        $this->photo = '';
        $this->resultKind = 'success';
        $this->resultMessage = "Absen masuk tercatat {$now->format('H:i')}. Selamat bekerja!";
    }
}; ?>

<div class="absen-wrap">
    <style>
        .absen-wrap{min-height:100vh;padding:24px 16px 48px;display:flex;flex-direction:column;align-items:center;
            background:linear-gradient(160deg,#fff4f9 0%,#eef2ff 100%);font-family:system-ui,-apple-system,"Segoe UI",sans-serif}
        .absen-card{width:100%;max-width:440px;background:#fff;border-radius:18px;padding:26px 22px;
            box-shadow:0 12px 40px rgba(76,29,94,.12)}
        .absen-card + .absen-card{margin-top:16px}
        .absen-title{margin:0 0 4px;font-size:22px;font-weight:700;color:#2b1b3d}
        .absen-sub{margin:0 0 18px;font-size:14px;color:#6b6480}
        .absen-who{padding:14px;border-radius:12px;background:#f7f4ff;margin-bottom:18px}
        .absen-name{font-size:18px;font-weight:700;color:#2b1b3d;margin:0}
        .absen-outlet{font-size:13px;color:#6b6480;margin:2px 0 0}
        .absen-btn{width:100%;padding:16px;border:0;border-radius:12px;color:#fff;
            font-size:17px;font-weight:600;cursor:pointer}
        .btn-in{background:#7c3aed}.btn-out{background:#db2777}
        .absen-btn:disabled{background:#c4b5e8;cursor:not-allowed}
        .absen-note{margin:14px 0 0;font-size:12px;text-align:center;color:#8a81a0}
        .absen-alert{padding:12px 14px;border-radius:10px;font-size:14px;margin-bottom:18px;line-height:1.45}
        .absen-ok{background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0}
        .absen-bad{background:#fef2f2;color:#991b1b;border:1px solid #fecaca}
        .absen-geo{display:flex;align-items:center;gap:8px;font-size:12px;margin-bottom:18px;color:#6b6480}
        .absen-dot{width:8px;height:8px;border-radius:50%;flex:none}
        .dot-wait{background:#f59e0b}.dot-ok{background:#10b981}.dot-off{background:#ef4444}
        .absen-h2{margin:0 0 14px;font-size:16px;font-weight:700;color:#2b1b3d}
        .absen-stats{display:flex;gap:10px;margin-bottom:16px}
        .absen-stat{flex:1;padding:12px 10px;border-radius:12px;background:#f7f4ff;text-align:center}
        .absen-stat b{display:block;font-size:19px;color:#2b1b3d}
        .absen-stat span{font-size:11px;color:#6b6480}
        .absen-table{width:100%;border-collapse:collapse;font-size:13px}
        .absen-table th{text-align:left;padding:8px 6px;border-bottom:1px solid #ece8f5;
            font-size:11px;text-transform:uppercase;letter-spacing:.04em;color:#8a81a0;font-weight:600}
        .absen-table td{padding:9px 6px;border-bottom:1px solid #f4f1fa;color:#3b3050}
        .absen-late{color:#b91c1c;font-weight:600}
        .absen-empty{padding:18px 0;text-align:center;font-size:13px;color:#8a81a0}
        .absen-logout{display:block;margin:18px auto 0;max-width:440px;width:100%;text-align:center;
            font-size:13px;color:#7c3aed;text-decoration:none}
        .absen-cam{margin-bottom:18px}
        .absen-shot{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;padding:14px;
            border:2px dashed #cfc4ea;border-radius:12px;background:#faf8ff;color:#6d3ec4;
            font-size:15px;font-weight:600;cursor:pointer}
        .absen-shot input{display:none}
        .absen-preview{position:relative;border-radius:12px;overflow:hidden;background:#000}
        .absen-preview img{display:block;width:100%;max-height:340px;object-fit:contain}
        .absen-retake{position:absolute;right:10px;bottom:10px;padding:8px 14px;border:0;border-radius:8px;
            background:rgba(0,0,0,.65);color:#fff;font-size:13px;font-weight:600;cursor:pointer}
        .absen-camnote{margin:8px 0 0;font-size:11px;color:#8a81a0;text-align:center}
        .absen-busy{text-align:center;font-size:13px;color:#6b6480;padding:12px}
    </style>

    @php($open = $this->openSession())
    @php($ringkasan = $this->ringkasan())

    <div class="absen-card">
        <h1 class="absen-title">Absensi</h1>
        <p class="absen-sub">NEO PHOTO &middot; {{ now()->translatedFormat('l, d F Y') }}</p>

        <div class="absen-who">
            <p class="absen-name">{{ auth()->user()->name }}</p>
            <p class="absen-outlet">
                {{ auth()->user()->outlet ?: 'Outlet belum diatur' }}
                @if (auth()->user()->shift_start)
                    &middot; masuk {{ \Illuminate\Support\Str::substr(auth()->user()->shift_start, 0, 5) }}
                @endif
            </p>
        </div>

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
                <span>Lokasi tidak diizinkan &mdash; absen tetap bisa, tanpa titik lokasi</span>
            @else
                <span>Mendeteksi lokasi&hellip;</span>
            @endif
        </div>

        @if ($open)
            <p class="absen-sub">Masuk sejak <strong>{{ $open->clock_in_at->format('H:i') }}</strong>.</p>
        @endif

        <div class="absen-cam" id="absen-cam">
            @if ($photo === '')
                <label class="absen-shot" id="absen-shot-label">
                    <span>&#128247;</span>
                    <span>Ambil Foto Selfie</span>
                    <input type="file" accept="image/*" capture="user" id="absen-file">
                </label>
                <div class="absen-busy" id="absen-busy" style="display:none">Memproses foto&hellip;</div>
                <p class="absen-camnote">Foto wajib. Kameranya kebuka langsung, bukan ambil dari galeri.</p>
            @else
                <div class="absen-preview">
                    <img src="{{ $photo }}" alt="Foto absen">
                    <button type="button" class="absen-retake" wire:click="clearPhoto">Ulangi</button>
                </div>
            @endif
        </div>

        <button class="absen-btn {{ $open ? 'btn-out' : 'btn-in' }}"
                wire:click="submit" wire:loading.attr="disabled"
                @disabled($photo === '')>
            <span wire:loading.remove wire:target="submit">
                @if ($photo === '')
                    Ambil foto dulu
                @else
                    {{ $open ? 'Absen Pulang' : 'Absen Masuk' }}
                @endif
            </span>
            <span wire:loading wire:target="submit">Menyimpan&hellip;</span>
        </button>

        <p class="absen-note">Waktu dan lokasi dicatat otomatis saat tombol ditekan.</p>
    </div>

    <div class="absen-card">
        <h2 class="absen-h2">Absen saya bulan ini</h2>

        <div class="absen-stats">
            <div class="absen-stat"><b>{{ $ringkasan['hari'] }}</b><span>HARI</span></div>
            <div class="absen-stat"><b>{{ $ringkasan['jam'] }}</b><span>JAM KERJA</span></div>
            <div class="absen-stat"><b>{{ $ringkasan['telat'] }}</b><span>MENIT TELAT</span></div>
        </div>

        <h2 class="absen-h2">Riwayat 30 hari terakhir</h2>

        @php($riwayat = $this->riwayat())

        @if ($riwayat->isEmpty())
            <p class="absen-empty">Belum ada catatan absen.</p>
        @else
            <table class="absen-table">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Masuk</th>
                        <th>Pulang</th>
                        <th>Durasi</th>
                        <th>Foto</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($riwayat as $row)
                        @php($menit = $row->workedMinutes())
                        <tr>
                            <td>{{ $row->clock_in_at->translatedFormat('d M') }}</td>
                            <td>
                                {{ $row->clock_in_at->format('H:i') }}
                                @if ($row->late_minutes)
                                    <span class="absen-late">+{{ $row->late_minutes }}m</span>
                                @endif
                            </td>
                            <td>{{ $row->clock_out_at?->format('H:i') ?? '—' }}</td>
                            <td>{{ $menit === null ? '—' : intdiv($menit, 60).'j '.($menit % 60).'m' }}</td>
                            <td>
                                @if ($row->hasPhoto('in'))
                                    <a href="{{ route('attendance.photo', [$row, 'in']) }}" target="_blank" rel="noopener">masuk</a>
                                @endif
                                @if ($row->hasPhoto('out'))
                                    &middot;
                                    <a href="{{ route('attendance.photo', [$row, 'out']) }}" target="_blank" rel="noopener">pulang</a>
                                @endif
                                @if (! $row->hasPhoto('in') && ! $row->hasPhoto('out'))
                                    <span style="color:#8a81a0">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <a href="{{ route('customer.logout') }}" class="absen-logout">Keluar dari akun</a>

    <script>
        // Sisi panjang foto setelah diperkecil. 1280px bikin muka masih jelas
        // kebaca tapi ukuran berkasnya tetap sekitar 300 KB.
        const ABSEN_MAX_EDGE = 1280;
        const ABSEN_QUALITY  = 0.85;

        document.addEventListener('livewire:initialized', () => {
            if (!navigator.geolocation) {
                @this.call('setGeoDenied');
            } else {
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
            }
        });

        // Pakai delegasi: input filenya hilang dan muncul lagi setiap Livewire
        // menggambar ulang komponennya.
        document.addEventListener('change', async (event) => {
            if (event.target.id !== 'absen-file') {
                return;
            }

            const file = event.target.files && event.target.files[0];
            if (!file) {
                return;
            }

            const label = document.getElementById('absen-shot-label');
            const busy  = document.getElementById('absen-busy');
            if (label) { label.style.display = 'none'; }
            if (busy)  { busy.style.display = 'block'; }

            try {
                @this.call('setPhoto', await absenShrink(file));
            } catch (e) {
                if (label) { label.style.display = 'flex'; }
                if (busy)  { busy.style.display = 'none'; }
                alert('Foto gagal diproses, coba ambil ulang.');
            }
        });

        async function absenShrink(file) {
            const bitmap = await absenDecode(file);
            const scale  = Math.min(1, ABSEN_MAX_EDGE / Math.max(bitmap.width, bitmap.height));

            const canvas = document.createElement('canvas');
            canvas.width  = Math.round(bitmap.width * scale);
            canvas.height = Math.round(bitmap.height * scale);

            const ctx = canvas.getContext('2d');
            // Penghalusan kualitas tinggi supaya hasil perkecilannya tidak pecah.
            ctx.imageSmoothingEnabled = true;
            ctx.imageSmoothingQuality = 'high';
            ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);

            if (bitmap.close) { bitmap.close(); }

            return canvas.toDataURL('image/jpeg', ABSEN_QUALITY);
        }

        // createImageBitmap menghormati orientasi EXIF, jadi foto dari kamera
        // depan tidak kebalik. Kalau browsernya belum punya, jatuh ke <img>.
        async function absenDecode(file) {
            if (window.createImageBitmap) {
                try {
                    return await createImageBitmap(file, { imageOrientation: 'from-image' });
                } catch (e) {
                    // Lanjut ke cara cadangan di bawah.
                }
            }

            return await new Promise((resolve, reject) => {
                const url = URL.createObjectURL(file);
                const img = new Image();
                img.onload = () => { URL.revokeObjectURL(url); resolve(img); };
                img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('decode gagal')); };
                img.src = url;
            });
        }
    </script>
</div>
