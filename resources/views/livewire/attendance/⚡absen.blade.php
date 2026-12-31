<?php

use App\Exceptions\AttendancePhotoException;
use App\Models\Attendance;
use App\Models\Shift;
use App\Models\User;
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

    public ?int $retakeAttendanceId = null;

    public string $retakeWhich = '';

    /**
     * Shift yang dipilih karyawan untuk absen masuk kali ini. Sengaja tidak
     * ditebak dari jam sekarang: menebak "yang paling dekat" justru bisa
     * menandai orang yang telat parah sebagai shift berikutnya, dan telatnya
     * hilang begitu saja.
     */
    public ?int $shiftId = null;

    /** Catatan opsional yang diisi karyawan saat absen pulang. */
    public string $catatan = '';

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

    /**
     * Pilihan shift yang bisa dipakai karyawan hari ini.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Shift>
     */
    public function shifts()
    {
        return Shift::aktif();
    }

    public function pilihShift(int $id): void
    {
        $this->shiftId = $id;
        $this->resultMessage = '';
        $this->resultKind = '';
    }

    /** Sesi yang sedang berjalan, menentukan tombol masuk atau pulang. */
    public function openSession(): ?Attendance
    {
        return auth()->user()?->openAttendance();
    }

    private function editableAttendance(User $user): ?Attendance
    {
        return $user->openAttendance()
            ?? $user->attendances()
                ->where('clock_in_at', '>=', Carbon::now()->subDays(30))
                ->latest('clock_in_at')
                ->latest('id')
                ->first();
    }

    /** Urutan absen yang berikutnya untuk sesi kerja yang sedang berjalan. */
    public function attendanceStep(): string
    {
        $open = $this->openSession();

        if ($open === null) {
            return 'in';
        }

        if ($open->break_out_at === null) {
            return 'break_out';
        }

        if ($open->break_in_at === null) {
            return 'break_in';
        }

        return 'out';
    }

    public function attendanceStepLabel(): string
    {
        return match ($this->attendanceStep()) {
            'in' => 'Absen 1. Clock In',
            'break_out' => 'Absen 2. Break Time Out',
            'break_in' => 'Absen 3. Break Time In',
            'out' => 'Absen 4. Clock Out',
        };
    }

    public function photoActionLabel(): string
    {
        if ($this->retakeAttendanceId !== null) {
            return match ($this->retakeWhich) {
                'in' => 'Absen 1. Clock In',
                'break_out' => 'Absen 2. Break Time Out',
                'break_in' => 'Absen 3. Break Time In',
                'out' => 'Absen 4. Clock Out',
                default => 'Foto Absen',
            };
        }

        return $this->attendanceStepLabel();
    }

    public function startPhotoRetake(int $attendanceId, string $which): void
    {
        $user = auth()->user();
        $timestampColumn = match ($which) {
            'in' => 'clock_in_at',
            'break_out' => 'break_out_at',
            'break_in' => 'break_in_at',
            'out' => 'clock_out_at',
            default => null,
        };

        if ($user === null || ! $user->isKaryawan() || $timestampColumn === null) {
            $this->resultKind = 'error';
            $this->resultMessage = 'Foto absen tidak dapat diubah.';

            return;
        }

        $attendance = $this->editableAttendance($user);

        if (
            $attendance === null
            || $attendance->id !== $attendanceId
            || $attendance->{$timestampColumn} === null
        ) {
            $this->resultKind = 'error';
            $this->resultMessage = 'Foto absen tidak dapat diubah.';

            return;
        }

        $this->retakeAttendanceId = $attendance->id;
        $this->retakeWhich = $which;
        $this->photo = '';
        $this->resultMessage = '';
        $this->resultKind = '';
        $this->dispatch('attendance-photo-retake-started');
    }

    public function cancelPhotoRetake(): void
    {
        $this->retakeAttendanceId = null;
        $this->retakeWhich = '';
        $this->photo = '';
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
            ->orderByDesc('id')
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
            'menit' => $menit,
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

        if ($this->retakeAttendanceId !== null) {
            $timestampColumn = match ($this->retakeWhich) {
                'in' => 'clock_in_at',
                'break_out' => 'break_out_at',
                'break_in' => 'break_in_at',
                'out' => 'clock_out_at',
                default => null,
            };

            $attendance = $timestampColumn === null
                ? null
                : $this->editableAttendance($user);

            if (
                $attendance === null
                || $attendance->id !== $this->retakeAttendanceId
                || $attendance->{$timestampColumn} === null
            ) {
                $this->resultKind = 'error';
                $this->resultMessage = 'Foto absen tidak dapat diubah.';
                $this->photo = '';
                $this->retakeAttendanceId = null;
                $this->retakeWhich = '';

                return;
            }

            try {
                $photos->replace($attendance, $this->retakeWhich, $this->photo);
            } catch (AttendancePhotoException $e) {
                $this->resultKind = 'error';
                $this->resultMessage = $e->getMessage();
                $this->photo = '';

                return;
            }

            $label = $this->photoActionLabel();
            $this->photo = '';
            $this->retakeAttendanceId = null;
            $this->retakeWhich = '';
            $this->resultKind = 'success';
            $this->resultMessage = 'Foto '.$label.' berhasil diperbarui.';

            return;
        }

        $now = Carbon::now();
        $open = $user->openAttendance($now);
        $which = $this->attendanceStep();

        $shift = null;

        if ($open === null) {
            $shift = $this->shifts()->firstWhere('id', $this->shiftId);

            if ($shift === null) {
                $this->resultKind = 'error';
                $this->resultMessage = 'Pilih shift dulu: pagi atau siang.';

                return;
            }
        }

        if (mb_strlen($this->catatan) > 500) {
            $this->resultKind = 'error';
            $this->resultMessage = 'Catatan kepanjangan, maksimal 500 huruf.';

            return;
        }

        // Foto disimpan lebih dulu: kalau gagal, tidak ada absen setengah jadi
        // yang tercatat tanpa bukti foto.
        try {
            $photoPath = $photos->store($this->photo, $user->id, $which, $now, $open);
        } catch (AttendancePhotoException $e) {
            $this->resultKind = 'error';
            $this->resultMessage = $e->getMessage();
            $this->photo = '';

            return;
        }

        if ($open) {
            if ($which === 'break_out') {
                $open->update([
                    'break_out_at' => $now,
                    'break_out_lat' => $this->lat,
                    'break_out_lng' => $this->lng,
                    'break_out_accuracy' => $this->accuracy,
                    'break_out_photo_path' => $photoPath,
                ]);
                $this->photo = '';
                $this->resultKind = 'success';
                $this->resultMessage = 'Absen 2. Break Time Out tercatat '.$now->format('H:i').'.';

                return;
            }

            if ($which === 'break_in') {
                $open->update([
                    'break_in_at' => $now,
                    'break_in_lat' => $this->lat,
                    'break_in_lng' => $this->lng,
                    'break_in_accuracy' => $this->accuracy,
                    'break_in_photo_path' => $photoPath,
                ]);
                $this->photo = '';
                $this->resultKind = 'success';
                $this->resultMessage = 'Absen 3. Break Time In tercatat '.$now->format('H:i').'.';

                return;
            }

            if ($which === 'out') {
                $catatan = trim($this->catatan);

                $open->update([
                    'clock_out_at' => $now,
                    'clock_out_lat' => $this->lat,
                    'clock_out_lng' => $this->lng,
                    'clock_out_accuracy' => $this->accuracy,
                    'clock_out_photo_path' => $photoPath,
                    'clock_out_note' => $catatan === '' ? null : $catatan,
                ]);

                $worked = $open->fresh()->workedMinutes() ?? 0;

                $this->photo = '';
                $this->catatan = '';
                $this->resultKind = 'success';
                $this->resultMessage = sprintf(
                    'Absen 4. Clock Out tercatat %s. Lama kerja %d jam %d menit.',
                    $now->format('H:i'),
                    intdiv($worked, 60),
                    $worked % 60,
                );

                return;
            }
        }

        Attendance::create([
            'user_id' => $user->id,
            'outlet' => $user->outlet,
            'shift_id' => $shift->id,
            'clock_in_at' => $now,
            'clock_in_lat' => $this->lat,
            'clock_in_lng' => $this->lng,
            'clock_in_accuracy' => $this->accuracy,
            'clock_in_photo_path' => $photoPath,
            'late_minutes' => $shift->lateMinutesFor($now),
        ]);

        $this->photo = '';
        $this->shiftId = null;
        $this->resultKind = 'success';
        $this->resultMessage = sprintf(
            'Absen 1. Clock In shift %s tercatat %s. Selamat bekerja!',
            $shift->nama,
            $now->format('H:i'),
        );
    }
}; ?>

<div class="absen-wrap">
    <style>
        /* Padding dan border ikut lebar, supaya kotak 100% tidak jebol keluar kartu. */
        .absen-wrap, .absen-wrap *, .absen-wrap *::before, .absen-wrap *::after{box-sizing:border-box}
        .absen-wrap{--ink:#2D1B3D;--muted:#7A608C;--line:#F2DCEB;--pink:#E8458A;
            --ok:#1E8E5A;--ok-bg:#E3F7EF;--bad:#B3203F;--bad-bg:#FDE7EC;--warn:#B76200;
            min-height:100vh;padding:24px 16px 40px;display:flex;flex-direction:column;align-items:center;
            background:#FFF6FA;font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color:var(--ink)}
        .absen-card{width:100%;max-width:440px;background:#fff;border:1px solid var(--line);
            border-radius:16px;padding:20px}
        .absen-card + .absen-card{margin-top:14px}
        .absen-title{margin:0;font-size:24px;font-weight:800}
        .absen-sub{margin:4px 0 18px;font-size:14px;color:var(--muted)}
        .absen-who{padding:14px;border-radius:12px;background:#FFFCFD;border:1px solid var(--line);margin-bottom:16px}
        .absen-name{margin:0;font-size:18px;font-weight:800}
        .absen-outlet{margin:3px 0 0;font-size:13px;color:var(--muted)}
        .absen-shift{display:inline-block;margin-top:7px;padding:3px 10px;border-radius:99px;
            background:#F4EEFB;color:#5B3FD1;font-size:11px;font-weight:700}
        .absen-btn{width:100%;padding:16px;border:0;border-radius:12px;background:var(--pink);color:#fff;
            font-size:17px;font-weight:700;font-family:inherit;cursor:pointer}
        .absen-btn.out{background:#5B3FD1}
        .absen-btn:disabled{background:#EBD9E4;color:#9C8AA6;cursor:not-allowed}
        .absen-note{margin:12px 0 0;font-size:12px;text-align:center;color:var(--muted);line-height:1.5}
        .absen-alert{padding:12px 14px;border-radius:10px;font-size:14px;margin-bottom:16px;line-height:1.5}
        .absen-ok{background:var(--ok-bg);color:var(--ok);border:1px solid #A7E8CC}
        .absen-bad{background:var(--bad-bg);color:var(--bad);border:1px solid #F7C2CF}
        .absen-geo{display:flex;align-items:center;gap:8px;font-size:12px;margin-bottom:16px;color:var(--muted)}
        .absen-cam{margin-bottom:16px}
        .absen-shot{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;padding:16px;
            border:2px dashed var(--line);border-radius:12px;background:#FFFCFD;color:var(--pink);
            font-size:15px;font-weight:700;cursor:pointer}
        .absen-shot input{display:none}
        .absen-preview{position:relative;border-radius:12px;overflow:hidden;background:#2D1B3D}
        .absen-preview img{display:block;width:100%;max-height:340px;object-fit:contain}
        .absen-retake{position:absolute;right:10px;bottom:10px;padding:8px 15px;border:0;border-radius:99px;
            background:rgba(45,27,61,.8);color:#fff;font-size:13px;font-weight:700;font-family:inherit;cursor:pointer}
        .absen-camnote{margin:8px 0 0;font-size:11px;color:var(--muted);text-align:center}
        .absen-field{margin-bottom:16px}
        .absen-label{display:flex;align-items:center;gap:7px;margin-bottom:8px;
            font-size:13px;font-weight:700;color:var(--muted)}
        .absen-shiftpick{display:flex;gap:10px}
        .absen-pick{flex:1;display:flex;flex-direction:column;align-items:center;gap:2px;
            padding:13px 10px;border:2px solid var(--line);border-radius:12px;background:#FFFCFD;
            color:var(--ink);font-family:inherit;cursor:pointer}
        .absen-pick b{font-size:16px;font-weight:800}
        .absen-pick span{font-size:12px;color:var(--muted)}
        .absen-pick.on{border-color:var(--pink);background:#FFF0F6}
        .absen-pick.on b, .absen-pick.on span{color:var(--pink)}
        .absen-textarea{width:100%;padding:11px 13px;border:1px solid var(--line);border-radius:12px;
            background:#FFFCFD;color:var(--ink);font-family:inherit;font-size:14px;resize:vertical}
        .absen-textarea:focus{outline:0;border-color:var(--pink)}
        .absen-notecell{padding-top:0 !important;font-size:12px;color:var(--muted);
            white-space:normal;line-height:1.5}
        .absen-notecell .ic{vertical-align:-3px;margin-right:5px}
        .absen-table small{display:block;font-size:11px;font-weight:600}
        .absen-nowrap{white-space:nowrap}
        .absen-busy{text-align:center;font-size:13px;color:var(--muted);padding:14px}
        .absen-stats{display:flex;gap:9px;margin-bottom:18px}
        .absen-stat{flex:1;padding:12px 8px;border-radius:12px;background:#FFFCFD;
            border:1px solid var(--line);text-align:center}
        .absen-stat b{display:block;font-size:19px;font-variant-numeric:tabular-nums}
        .absen-stat span{font-size:10px;color:var(--muted);text-transform:uppercase;letter-spacing:.05em;font-weight:700}
        .absen-scroll{overflow-x:auto;-webkit-overflow-scrolling:touch}
        .absen-table{width:100%;border-collapse:collapse;font-size:13px}
        .absen-table th{text-align:left;padding:8px 6px;border-bottom:1px solid var(--line);
            font-size:10px;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);font-weight:700}
        .absen-table td{padding:10px 6px;border-bottom:1px solid #FBF4F8;font-variant-numeric:tabular-nums}
        .absen-table tr:last-child td{border-bottom:0}
        .absen-table a{color:var(--pink);font-weight:600}
        .absen-late{color:var(--bad);font-weight:700}
        .absen-dim{color:var(--muted)}
        .absen-empty{padding:18px 0;text-align:center;font-size:13px;color:var(--muted)}
        .absen-logout{display:inline-flex;align-items:center;gap:6px;margin:16px auto 0;
            font-size:13px;color:var(--muted);text-decoration:none}
        .absen-logout:hover{color:var(--ink)}
        .ic{width:18px;height:18px;flex:none;fill:none;stroke:currentColor;stroke-width:2;
            stroke-linecap:round;stroke-linejoin:round}
        .ic-sm{width:15px;height:15px}
        .ic-lg{width:22px;height:22px}
        .absen-h2{display:flex;align-items:center;gap:8px;margin:0 0 12px;font-size:15px;font-weight:800}
        .absen-h2 .ic{color:var(--pink)}
        .absen-geo .ic{color:inherit}
        .absen-alert{display:flex;align-items:flex-start;gap:9px}
        .absen-retake-cancel{margin-left:auto;padding:4px 10px;border:1px solid #A7E8CC;border-radius:8px;
            background:#fff;color:var(--ok);font:inherit;font-size:12px;font-weight:700;cursor:pointer}
        .absen-photolink{display:inline-flex;align-items:center;gap:4px;text-decoration:none;
            padding:3px}
        .absen-photo-retake{margin:2px;padding:3px 7px;border:1px solid var(--line);border-radius:8px;
            background:#fff;color:var(--pink);font:inherit;font-size:11px;font-weight:700;cursor:pointer}
        .absen-photo-retake-list{display:flex;flex-wrap:wrap;gap:6px}
    </style>

    @include('attendance.partials.icons')

    @php($open = $this->openSession())
    @php($riwayat = $this->riwayat())
    @php($editableAttendance = $open ?? $riwayat->first())
    @php($photoSteps = [
        'in' => ['label' => 'Absen 1. Clock In', 'at' => 'clock_in_at'],
        'break_out' => ['label' => 'Absen 2. Break Time Out', 'at' => 'break_out_at'],
        'break_in' => ['label' => 'Absen 3. Break Time In', 'at' => 'break_in_at'],
        'out' => ['label' => 'Absen 4. Clock Out', 'at' => 'clock_out_at'],
    ])
    @php($ringkasan = $this->ringkasan())

    <div class="absen-card">
        <h1 class="absen-title">Absensi</h1>
        <p class="absen-sub">NEO PHOTO &middot; {{ now()->translatedFormat('l, d F Y') }}</p>

        <div class="absen-who">
            <p class="absen-name">{{ auth()->user()->name }}</p>
            <p class="absen-outlet">{{ auth()->user()->outlet ?: 'Outlet belum diatur' }}</p>
            @if ($open?->shift)
                <span class="absen-shift">Shift {{ $open->shift->label() }}</span>
            @endif
        </div>

        @if ($resultMessage)
            <div class="absen-alert {{ $resultKind === 'success' ? 'absen-ok' : 'absen-bad' }}">
                <svg class="ic" style="margin-top:1px">
                    <use href="#{{ $resultKind === 'success' ? 'ic-cek' : 'ic-peringatan' }}"/>
                </svg>
                <span>{{ $resultMessage }}</span>
            </div>
        @endif

        <div class="absen-geo">
            <svg class="ic ic-sm" style="color:{{ $geoStatus === 'ready' ? 'var(--ok)' : ($geoStatus === 'denied' ? 'var(--bad)' : 'var(--warn)') }}">
                <use href="#{{ $geoStatus === 'denied' ? 'ic-peringatan' : 'ic-lokasi' }}"/>
            </svg>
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

        @if ($retakeAttendanceId !== null)
            <div class="absen-alert absen-ok">
                <span>Mengganti foto: <strong>{{ $this->photoActionLabel() }}</strong></span>
                <button type="button" class="absen-retake-cancel" wire:click="cancelPhotoRetake">Batal</button>
            </div>
        @elseif ($open)
            <div class="absen-field">
                <label class="absen-label" for="absen-catatan">
                    <svg class="ic ic-sm"><use href="#ic-catatan"/></svg>
                    Catatan (boleh dikosongkan)
                </label>
                <textarea class="absen-textarea" id="absen-catatan" rows="3" maxlength="500"
                          wire:model="catatan"
                          placeholder="Misal: AC rusak, lembur bantu event, titip kunci ke Budi"></textarea>
            </div>
        @else
            <div class="absen-field">
                <span class="absen-label">
                    <svg class="ic ic-sm"><use href="#ic-jam"/></svg>
                    Masuk shift apa?
                </span>
                @php($pilihan = $this->shifts())
                @if ($pilihan->isEmpty())
                    <p class="absen-camnote" style="text-align:left">
                        Belum ada shift aktif. Hubungi admin dulu.
                    </p>
                @else
                    <div class="absen-shiftpick">
                        @foreach ($pilihan as $pilih)
                            <button type="button"
                                    class="absen-pick {{ $shiftId === $pilih->id ? 'on' : '' }}"
                                    wire:click="pilihShift({{ $pilih->id }})"
                                    aria-pressed="{{ $shiftId === $pilih->id ? 'true' : 'false' }}">
                                <b>{{ $pilih->nama }}</b>
                                <span>{{ $pilih->jamMasukSingkat() }}</span>
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        <div class="absen-cam" id="absen-cam">
            @if ($photo === '')
                <label class="absen-shot" id="absen-shot-label">
                    <svg class="ic ic-lg"><use href="#ic-kamera"/></svg>
                    <span>{{ $this->photoActionLabel() }} &mdash; Ambil Foto</span>
                    <input type="file" accept="image/*" capture="user" id="absen-file">
                </label>
                <div class="absen-busy" id="absen-busy" style="display:none">Memproses foto&hellip;</div>
                <p class="absen-camnote">Foto wajib. Kameranya kebuka langsung, bukan ambil dari galeri.</p>
            @else
                <div class="absen-preview">
                    <img src="{{ $photo }}" alt="Foto absen">
                    <button type="button" class="absen-retake" wire:click="clearPhoto">
                        <svg class="ic ic-sm" style="vertical-align:-2px"><use href="#ic-ulangi"/></svg>
                        Ulangi
                    </button>
                </div>
            @endif
        </div>

        @php($belumPilihShift = $retakeAttendanceId === null && ! $open && $shiftId === null)

        <button class="absen-btn {{ $open ? 'out' : '' }}"
                wire:click="submit" wire:loading.attr="disabled"
                @disabled($photo === '' || $belumPilihShift)>
            <span wire:loading.remove wire:target="submit"
                  style="display:inline-flex;align-items:center;justify-content:center;gap:8px">
                @if ($belumPilihShift)
                    <svg class="ic"><use href="#ic-jam"/></svg>
                    Pilih shift dulu
                @elseif ($photo === '')
                    <svg class="ic"><use href="#ic-kamera"/></svg>
                    {{ $this->photoActionLabel() }} &mdash; Ambil Foto
                @else
                    <svg class="ic"><use href="#{{ $retakeAttendanceId !== null ? 'ic-ulangi' : ($this->attendanceStep() === 'out' ? 'ic-pulang' : ($this->attendanceStep() === 'in' ? 'ic-masuk' : 'ic-jam')) }}"/></svg>
                    {{ $retakeAttendanceId !== null ? 'Simpan Foto Ulang' : $this->attendanceStepLabel() }}
                @endif
            </span>
            <span wire:loading wire:target="submit">Menyimpan&hellip;</span>
        </button>

        @if ($open && $editableAttendance)
            <div class="absen-field">
                <span class="absen-label">Ganti foto di shift ini</span>
                <div class="absen-photo-retake-list">
                    @foreach ($photoSteps as $which => $step)
                        @if ($editableAttendance->{$step['at']} !== null)
                            <button type="button" class="absen-photo-retake"
                                    title="Ganti foto {{ $step['label'] }}"
                                    wire:click="startPhotoRetake({{ $editableAttendance->id }}, '{{ $which }}')">
                                Ganti {{ $step['label'] }}
                            </button>
                        @endif
                    @endforeach
                </div>
            </div>
        @endif

        <p class="absen-note">Waktu dan lokasi dicatat otomatis saat tombol ditekan.</p>
    </div>

    <div class="absen-card">
        <h2 class="absen-h2"><svg class="ic"><use href="#ic-jam"/></svg> Absen saya bulan ini</h2>

        <div class="absen-stats">
            <div class="absen-stat"><b>{{ $ringkasan['hari'] }}</b><span>HARI</span></div>
            <div class="absen-stat">
                <b>{{ intdiv($ringkasan['menit'], 60) }}j {{ $ringkasan['menit'] % 60 }}m</b>
                <span>JAM KERJA</span>
            </div>
            <div class="absen-stat"><b>{{ $ringkasan['telat'] }}</b><span>MENIT TELAT</span></div>
        </div>

        <h2 class="absen-h2"><svg class="ic"><use href="#ic-daftar"/></svg> Riwayat 30 hari terakhir</h2>

        @if ($riwayat->isEmpty())
            <p class="absen-empty">Belum ada catatan absen.</p>
        @else
            <div class="absen-scroll">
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
                            <td class="absen-nowrap">
                                {{ $row->clock_in_at->translatedFormat('d M') }}
                                <small class="absen-dim">{{ $row->shiftName() }}</small>
                            </td>
                            <td>
                                {{ $row->clock_in_at->format('H:i') }}
                                @if ($row->late_minutes)
                                    <span class="absen-late">+{{ $row->late_minutes }}m</span>
                                @endif
                            </td>
                            <td>{{ $row->clock_out_at?->format('H:i') ?? '—' }}</td>
                            <td class="absen-nowrap">{{ $menit === null ? '—' : intdiv($menit, 60).'j '.($menit % 60).'m' }}</td>
                            <td class="absen-nowrap">
                                @foreach ($photoSteps as $which => $step)
                                    @if ($row->hasPhoto($which))
                                        <a class="absen-photolink" target="_blank" rel="noopener"
                                           title="Lihat foto {{ $step['label'] }}" aria-label="Lihat foto {{ $step['label'] }}"
                                           href="{{ $row->photoUrl($which) }}">
                                            <svg class="ic ic-sm"><use href="#ic-{{ $which === 'out' ? 'pulang' : ($which === 'in' ? 'masuk' : 'jam') }}"/></svg>
                                        </a>
                                    @endif
                                    @if (! $open && $editableAttendance?->is($row) && $row->{$step['at']} !== null)
                                        <button type="button" class="absen-photo-retake"
                                                title="Ganti foto {{ $step['label'] }}"
                                                wire:click="startPhotoRetake({{ $row->id }}, '{{ $which }}')">
                                            {{ $row->hasPhoto($which) ? 'Ganti' : 'Tambah' }}
                                        </button>
                                    @endif
                                @endforeach
                            </td>
                        </tr>
                        @if ($row->clock_out_note)
                            <tr>
                                <td class="absen-notecell" colspan="5">
                                    <svg class="ic ic-sm"><use href="#ic-catatan"/></svg>{{ $row->clock_out_note }}
                                </td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </div>

    <a href="{{ route('customer.logout') }}" class="absen-logout">
        <svg class="ic ic-sm"><use href="#ic-keluar"/></svg> Keluar dari akun
    </a>

    <script>
        // Sisi panjang foto setelah diperkecil. 1280px bikin muka masih jelas
        // kebaca tapi ukuran berkasnya tetap sekitar 300 KB.
        const ABSEN_MAX_EDGE = 1280;
        const ABSEN_QUALITY  = 0.85;

        document.addEventListener('livewire:initialized', () => {
            Livewire.on('attendance-photo-retake-started', () => {
                document.getElementById('absen-cam')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });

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
