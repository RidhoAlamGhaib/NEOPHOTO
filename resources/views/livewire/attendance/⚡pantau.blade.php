<?php

use App\Models\Attendance;
use App\Models\Outlet;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Component;

new class extends Component
{
    /** Every request of this component: only for who may see "Pantau hari ini" (Hak Akses Dashboard). */
    public function boot(): void
    {
        abort_unless(auth()->user()?->canSee('absensi_monitor'), 403);
    }

    /** Tanggal yang dipantau. Default hari ini, bisa digeser ke hari sebelumnya. */
    public string $tanggal = '';

    public string $outletFilter = 'all';

    /** Hanya karyawan yang masih aktif, supaya papan tidak penuh akun lama. */
    public bool $aktifSaja = true;

    /**
     * Hasil rows() dalam satu render. Ringkasan dan tabel memakai data yang
     * sama, jadi query-nya cukup sekali.
     *
     * @var array<int, array<string, mixed>>|null
     */
    private ?array $cachedRows = null;

    public function mount(): void
    {
        $this->tanggal = Carbon::now()->format('Y-m-d');
    }

    /** Tombol muat ulang: Livewire sudah menghitung ulang tiap render. */
    public function muatUlang(): void
    {
        $this->cachedRows = null;
    }

    public function hariIni(): bool
    {
        return $this->tanggal === Carbon::now()->format('Y-m-d');
    }

    /** Termasuk outlet yang sudah tutup, supaya hari lama tetap terbaca. */
    public function outletFilters(): array
    {
        return Outlet::allNames();
    }

    /**
     * Satu baris per karyawan: sesi absennya di tanggal itu, kalau ada.
     *
     * @return array<int, array<string, mixed>>
     */
    public function rows(): array
    {
        if ($this->cachedRows !== null) {
            return $this->cachedRows;
        }

        $from = Carbon::parse($this->tanggal)->startOfDay();
        $to = Carbon::parse($this->tanggal)->endOfDay();

        $karyawan = User::query()
            ->where('role', User::ROLE_KARYAWAN)
            ->when($this->outletFilter !== 'all', fn ($q) => $q->where('outlet', $this->outletFilter))
            ->when($this->aktifSaja, fn ($q) => $q->where('is_active', true))
            ->orderBy('outlet')
            ->orderBy('name')
            ->get();

        // Satu query untuk semua orang, bukan satu query per orang.
        $sesi = Attendance::query()
            ->with('shift:id,nama,jam_masuk')
            ->whereIn('user_id', $karyawan->pluck('id'))
            ->whereBetween('clock_in_at', [$from, $to])
            ->orderBy('clock_in_at')
            ->get()
            ->groupBy('user_id');

        return $this->cachedRows = $karyawan->map(function (User $user) use ($sesi): array {
            /** @var \Illuminate\Support\Collection<int, Attendance> $punya */
            $punya = $sesi->get($user->id, collect());
            $terakhir = $punya->last();

            return [
                'user' => $user,
                'sesi' => $punya,
                'terakhir' => $terakhir,
                'status' => $this->statusOf($terakhir),
            ];
        })->all();
    }

    /**
     * Status kehadiran satu karyawan, dibaca dari sesi absen terakhirnya.
     * Nilainya: 'belum', 'kerja', 'telat', 'pulang'.
     */
    private function statusOf(?Attendance $sesi): string
    {
        if ($sesi === null) {
            return 'belum';
        }

        if ($sesi->clock_out_at !== null) {
            return 'pulang';
        }

        return ($sesi->late_minutes ?? 0) > 0 ? 'telat' : 'kerja';
    }

    /**
     * Jumlah tiap status, untuk kotak ringkasan di atas tabel.
     *
     * @return array{total: int, hadir: int, belum: int, telat: int, kerja: int, pulang: int}
     */
    public function ringkasan(): array
    {
        $rows = collect($this->rows());
        $hitung = fn (string $status): int => $rows->where('status', $status)->count();

        return [
            'total' => $rows->count(),
            'hadir' => $rows->where('status', '!=', 'belum')->count(),
            'belum' => $hitung('belum'),
            'telat' => $hitung('telat'),
            'kerja' => $hitung('kerja') + $hitung('telat'),
            'pulang' => $hitung('pulang'),
        ];
    }

    /** Jam masuk shift yang sudah lewat, supaya 'belum absen' tidak bikin panik pagi-pagi. */
    public function shiftTerawal(): ?Shift
    {
        return Shift::aktif()->first();
    }
}; ?>

<div class="pt">
    <style>
        .pt, .pt *, .pt *::before, .pt *::after{box-sizing:border-box}
        .pt{--ink:#2D1B3D;--muted:#7A608C;--line:#F2DCEB;--pink:#E8458A;--pink-bg:#FFF0F7;
            --ok:#1E8E5A;--ok-bg:#E3F7EF;--bad:#B3203F;--bad-bg:#FDE7EC;--warn:#B76200;--warn-bg:#FFF1DE;
            --mint:#38B2A0;--mint-bg:#DFF6F2;--off:#8A8496;--off-bg:#F0EEF3;
            font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color:var(--ink)}
        .pt-card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px;margin-bottom:16px}
        .pt-h{margin:0 0 4px;font-size:17px;font-weight:800;display:flex;align-items:center;gap:8px}
        .pt-h .ic{color:var(--pink)}
        .pt-hint{margin:0 0 14px;color:var(--muted);font-size:13px;line-height:1.5}
        .pt-row{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end}
        .pt-f{display:flex;flex-direction:column;gap:5px;min-width:150px;flex:1}
        .pt-f label{font-size:12px;color:var(--muted);font-weight:600}
        .pt-f input,.pt-f select{padding:9px 11px;border:1px solid var(--line);border-radius:10px;
            font-size:14px;font-family:inherit;color:var(--ink);background:#fff;min-width:0}
        .pt-f input:focus,.pt-f select:focus{outline:2px solid #F9D4E5;border-color:var(--pink)}
        .pt-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:10px 18px;
            border:0;border-radius:99px;background:var(--pink);color:#fff;font-size:14px;font-weight:700;
            font-family:inherit;cursor:pointer;text-decoration:none}
        .pt-btn.ghost{background:#fff;color:var(--ink);border:1px solid var(--line)}
        .pt-chk{display:flex;align-items:center;gap:7px;font-size:14px;font-weight:600;padding-bottom:10px}
        .pt-chk input{width:17px;height:17px;accent-color:var(--pink)}
        .pt-sum{display:grid;grid-template-columns:repeat(auto-fit,minmax(132px,1fr));gap:10px;margin-bottom:16px}
        .pt-box{border:1px solid var(--line);border-radius:14px;padding:14px;background:#fff}
        .pt-box b{display:block;font-size:26px;font-variant-numeric:tabular-nums;line-height:1.1}
        .pt-box span{font-size:12px;color:var(--muted);font-weight:600}
        .pt-box.hadir{background:var(--ok-bg);border-color:#A7E8CC}
        .pt-box.hadir b{color:var(--ok)}
        .pt-box.telat{background:var(--warn-bg);border-color:#F3D4A8}
        .pt-box.telat b{color:var(--warn)}
        .pt-box.belum{background:var(--bad-bg);border-color:#F6C2CE}
        .pt-box.belum b{color:var(--bad)}
        .pt-box.kerja{background:var(--mint-bg);border-color:#A9E6DD}
        .pt-box.kerja b{color:var(--mint)}
        .pt-scroll{overflow-x:auto;margin:0 -18px -18px;padding:0 18px 18px}
        .pt-t{width:100%;border-collapse:collapse;font-size:14px}
        .pt-t th{text-align:left;padding:9px 10px;border-bottom:1px solid var(--line);white-space:nowrap;
            font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);font-weight:700}
        .pt-t td{padding:11px 10px;border-bottom:1px solid #FBF4F8;vertical-align:middle}
        .pt-t tr:last-child td{border-bottom:0}
        .pt-t .num{font-variant-numeric:tabular-nums}
        .pt-name{font-weight:700}
        .pt-sub{color:var(--muted);font-size:12px}
        .pt-tag{display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:99px;
            font-size:11px;font-weight:700;white-space:nowrap}
        .pt-tag.pulang{background:var(--off-bg);color:var(--off)}
        .pt-tag.kerja{background:var(--mint-bg);color:var(--mint)}
        .pt-tag.telat{background:var(--warn-bg);color:var(--warn)}
        .pt-tag.belum{background:var(--bad-bg);color:var(--bad)}
        .pt-dim{color:var(--muted)}
        .pt-late{color:var(--bad);font-weight:700}
        .pt-thumb{width:34px;height:34px;object-fit:cover;border-radius:8px;border:1px solid var(--line);display:block}
        .pt-empty{padding:26px;text-align:center;color:var(--muted)}
        .pt-t a{color:var(--pink);font-weight:600}
        .ic{width:18px;height:18px;flex:none;fill:none;stroke:currentColor;stroke-width:2;
            stroke-linecap:round;stroke-linejoin:round}
        .ic-sm{width:14px;height:14px}
        @media (max-width:640px){
            .pt-f{min-width:100%}
            .pt-spacer{display:none}
            .pt-f-btn{flex:1 1 100%}
            .pt-f-btn .pt-btn{width:100%}
            .pt-card{padding:14px}
            .pt-scroll{margin:0 -14px -14px;padding:0 14px 14px}
        }
    </style>

    @include('attendance.partials.icons')

    {{-- ── Filter ──────────────────────────────────────────────────────── --}}
    <div class="pt-card">
        <div class="pt-row">
            <div class="pt-f">
                <label for="pt-tanggal">Tanggal</label>
                <input id="pt-tanggal" type="date" wire:model.live="tanggal"
                       max="{{ now()->format('Y-m-d') }}">
            </div>
            <div class="pt-f">
                <label for="pt-outlet">Outlet</label>
                <select id="pt-outlet" wire:model.live="outletFilter">
                    <option value="all">Semua outlet</option>
                    @foreach ($this->outletFilters() as $o)
                        <option value="{{ $o }}">{{ $o }}</option>
                    @endforeach
                </select>
            </div>
            <label class="pt-chk" for="pt-aktif">
                <input id="pt-aktif" type="checkbox" wire:model.live="aktifSaja">
                Cuma karyawan aktif
            </label>
            <div class="pt-f pt-f-btn" style="flex:0">
                <label class="pt-spacer">&nbsp;</label>
                <button type="button" class="pt-btn" wire:click="muatUlang">
                    <svg class="ic"><use href="#ic-ulangi"/></svg> Muat ulang
                </button>
            </div>
        </div>
    </div>

    @php
        $ringkasan = $this->ringkasan();
        $rows = $this->rows();
        $shiftAwal = $this->shiftTerawal();
    @endphp

    {{-- ── Ringkasan ───────────────────────────────────────────────────── --}}
    <div class="pt-sum">
        <div class="pt-box">
            <b class="num">{{ $ringkasan['total'] }}</b>
            <span>Karyawan</span>
        </div>
        <div class="pt-box hadir">
            <b class="num">{{ $ringkasan['hadir'] }}</b>
            <span>Sudah absen masuk</span>
        </div>
        <div class="pt-box telat">
            <b class="num">{{ $ringkasan['telat'] }}</b>
            <span>Telat</span>
        </div>
        <div class="pt-box kerja">
            <b class="num">{{ $ringkasan['kerja'] }}</b>
            <span>Belum absen pulang</span>
        </div>
        <div class="pt-box belum">
            <b class="num">{{ $ringkasan['belum'] }}</b>
            <span>Belum absen</span>
        </div>
    </div>

    {{-- ── Tabel ───────────────────────────────────────────────────────── --}}
    <div class="pt-card">
        <h2 class="pt-h"><svg class="ic"><use href="#ic-daftar"/></svg> Kehadiran {{ $this->hariIni() ? 'hari ini' : \Illuminate\Support\Carbon::parse($tanggal)->translatedFormat('j F Y') }}</h2>
        <p class="pt-hint">
            Diambil saat halaman ini dibuka, tidak jalan sendiri. Tekan Muat ulang buat lihat yang terbaru.
            @if ($shiftAwal)
                Shift paling pagi masuk {{ $shiftAwal->jamMasukSingkat() }}, jadi sebelum jam itu "belum absen" wajar.
            @endif
        </p>

        <div class="pt-scroll">
            <table class="pt-t">
                <thead>
                    <tr>
                        <th>Nama</th>
                        <th>Outlet</th>
                        <th>Status</th>
                        <th>Shift</th>
                        <th>Masuk</th>
                        <th>Telat</th>
                        <th>Pulang</th>
                        <th>Foto</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        @php
                            $sesi = $row['terakhir'];
                            $label = match ($row['status']) {
                                'belum' => 'Belum absen',
                                'telat' => 'Telat',
                                'kerja' => 'Masih kerja',
                                default => 'Sudah pulang',
                            };
                        @endphp
                        <tr>
                            <td>
                                <div class="pt-name">{{ $row['user']->name }}</div>
                                <div class="pt-sub">{{ $row['user']->email }}</div>
                            </td>
                            <td>{{ $row['user']->outlet ?? '—' }}</td>
                            <td><span class="pt-tag {{ $row['status'] }}">{{ $label }}</span></td>
                            <td>{{ $sesi?->shiftName() ?? '—' }}</td>
                            <td class="num">
                                @if ($sesi)
                                    {{ $sesi->clock_in_at->format('H:i') }}
                                    @if ($sesi->mapsUrl('in'))
                                        <a href="{{ $sesi->mapsUrl('in') }}" target="_blank" rel="noopener">
                                            <svg class="ic ic-sm"><use href="#ic-lokasi"/></svg>
                                        </a>
                                    @endif
                                @else
                                    <span class="pt-dim">—</span>
                                @endif
                            </td>
                            <td class="num">
                                @if ($sesi && ($sesi->late_minutes ?? 0) > 0)
                                    <span class="pt-late">{{ $sesi->late_minutes }} mnt</span>
                                @else
                                    <span class="pt-dim">—</span>
                                @endif
                            </td>
                            <td class="num">
                                @if ($sesi?->clock_out_at)
                                    {{ $sesi->clock_out_at->format('H:i') }}
                                @elseif ($sesi)
                                    <span class="pt-dim">belum</span>
                                @else
                                    <span class="pt-dim">—</span>
                                @endif
                            </td>
                            <td>
                                @php($attendancePhotos = $sesi ? ['in', 'break_out', 'break_in', 'out'] : [])
                                @foreach ($attendancePhotos as $which)
                                    @if ($sesi->hasPhoto($which))
                                        <a href="{{ $sesi->photoUrl($which) }}" target="_blank" rel="noopener"
                                           title="Foto {{ match ($which) { 'in' => 'Absen 1. Clock In', 'break_out' => 'Absen 2. Break Time Out', 'break_in' => 'Absen 3. Break Time In', 'out' => 'Absen 4. Clock Out' } }}">
                                            <img class="pt-thumb" alt="Foto absen {{ $which }} {{ $row['user']->name }}"
                                                 src="{{ $sesi->photoUrl($which) }}">
                                        </a>
                                    @endif
                                @endforeach
                                @if (! $sesi || collect($attendancePhotos)->every(fn (string $which): bool => ! $sesi->hasPhoto($which)))
                                    <span class="pt-dim">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="pt-empty">Belum ada karyawan di filter ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
