<?php

use App\Models\Attendance;
use App\Models\Outlet;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Component;

new class extends Component
{
    // ── Filter laporan ─────────────────────────────────────────────────────
    public string $from = '';

    public string $to = '';

    public string $outletFilter = 'all';

    // ── Form akun karyawan ─────────────────────────────────────────────────
    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $password = '';

    public string $outlet = '';

    public bool $isActive = true;

    public string $editName = '';

    public string $editEmail = '';

    public string $editPhone = '';

    public string $editPassword = '';

    public string $editOutlet = '';

    public bool $editIsActive = true;

    /**
     * Jam masuk tiap shift, dipakai form pengaturan shift.
     *
     * @var array<int, array{jam: string, toleransi: int}>
     */
    public array $shiftForm = [];

    public string $flash = '';

    /**
     * Every request of this component (also the later Livewire calls): only for who may see
     * the attendance report, as set on "Hak Akses Dashboard".
     */
    public function boot(): void
    {
        abort_unless(auth()->user()?->canManageAbsensi(), 403);
    }

    public function mount(): void
    {
        $this->from = Carbon::now()->startOfMonth()->format('Y-m-d');
        $this->to = Carbon::now()->format('Y-m-d');
        $this->outlet = Outlet::activeNames()[0] ?? '';
        $this->loadShiftForm();
    }

    // ── Pilihan dropdown ───────────────────────────────────────────────────

    /** @return array<int, string> */
    public function outletChoices(): array
    {
        return Outlet::activeNames();
    }

    /** Termasuk outlet yang sudah tutup, supaya riwayat lamanya tetap terbaca. */
    public function outletFilters(): array
    {
        return Outlet::allNames();
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Shift> */
    public function shifts()
    {
        return Shift::aktif();
    }

    // ── Laporan ────────────────────────────────────────────────────────────

    /** @return \Illuminate\Database\Eloquent\Collection<int, User> */
    private function karyawan()
    {
        return User::query()
            ->where('role', User::ROLE_KARYAWAN)
            ->when($this->outletFilter !== 'all', fn ($q) => $q->where('outlet', $this->outletFilter))
            ->orderBy('outlet')
            ->orderBy('name')
            ->get();
    }

    /**
     * Rekap per karyawan untuk rentang tanggal yang dipilih.
     *
     * @return array<int, array<string, mixed>>
     */
    public function stats(): array
    {
        $from = Carbon::parse($this->from)->startOfDay();
        $to = Carbon::parse($this->to)->endOfDay();

        $karyawan = $this->karyawan();

        $rows = Attendance::query()
            ->with('shift:id,nama')
            ->whereIn('user_id', $karyawan->pluck('id'))
            ->whereBetween('clock_in_at', [$from, $to])
            ->get()
            ->groupBy('user_id');

        return $karyawan->map(function (User $user) use ($rows): array {
            $sessions = $rows->get($user->id, collect());
            $workedMinutes = $sessions->sum(fn (Attendance $a): int => $a->workedMinutes() ?? 0);
            $lateSessions = $sessions->filter(fn (Attendance $a): bool => ($a->late_minutes ?? 0) > 0);

            return [
                'user' => $user,
                'days' => $sessions->pluck('clock_in_at')->map->format('Y-m-d')->unique()->count(),
                'minutes' => $workedMinutes,
                'late_count' => $lateSessions->count(),
                'late_minutes' => (int) $lateSessions->sum('late_minutes'),
                'open' => $sessions->whereNull('clock_out_at')->count(),
                'shifts' => $this->shiftBreakdown($sessions),
            ];
        })->all();
    }

    /**
     * Berapa kali karyawan masuk di tiap shift, misal ['Pagi' => 4, 'Siang' => 2].
     * Shift dipilih per absen, jadi satu orang bisa punya dua-duanya.
     *
     * @param  \Illuminate\Support\Collection<int, Attendance>  $sessions
     * @return array<string, int>
     */
    private function shiftBreakdown($sessions): array
    {
        return $sessions
            ->groupBy(fn (Attendance $a): string => $a->shift?->nama ?? 'Tanpa shift')
            ->map->count()
            ->sortKeys()
            ->all();
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Attendance> */
    public function recent()
    {
        $from = Carbon::parse($this->from)->startOfDay();
        $to = Carbon::parse($this->to)->endOfDay();

        return Attendance::query()
            ->with('user:id,name,outlet', 'shift:id,nama')
            ->whereBetween('clock_in_at', [$from, $to])
            ->when($this->outletFilter !== 'all', fn ($q) => $q->where('outlet', $this->outletFilter))
            ->latest('clock_in_at')
            ->limit(100)
            ->get();
    }

    // ── Akun karyawan ──────────────────────────────────────────────────────

    public function edit(int $id): void
    {
        $user = User::where('role', User::ROLE_KARYAWAN)->findOrFail($id);

        $this->editingId = $user->id;
        $this->editName = $user->name;
        $this->editEmail = $user->email;
        $this->editPhone = $user->phone ?? '';
        $this->editPassword = '';
        $this->editOutlet = $user->outlet ?? '';
        $this->editIsActive = (bool) $user->is_active;
        $this->flash = '';
        $this->resetErrorBag();
    }

    public function resetForm(): void
    {
        $this->reset('name', 'email', 'phone', 'password', 'isActive');
        $this->isActive = true;
        $this->outlet = Outlet::activeNames()[0] ?? '';
        $this->resetErrorBag();
    }

    public function cancelEdit(): void
    {
        $this->reset('editingId', 'editName', 'editEmail', 'editPhone', 'editPassword', 'editOutlet', 'editIsActive');
        $this->editIsActive = true;
        $this->resetErrorBag();
        $this->dispatch('employee-edit-closed');
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('users', 'email'),
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8'],
            'outlet' => ['required', 'string', Rule::in(Outlet::activeNames())],
            'isActive' => ['required', 'boolean'],
        ], [], [
            'name' => 'nama', 'email' => 'email', 'phone' => 'nomor telepon',
            'password' => 'password', 'outlet' => 'outlet', 'isActive' => 'status',
        ]);

        $attributes = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] === '' || $validated['phone'] === null ? null : $validated['phone'],
            'outlet' => $validated['outlet'],
            'role' => User::ROLE_KARYAWAN,
            'is_active' => $validated['isActive'],
        ];

        $attributes['password'] = $validated['password'];
        User::create($attributes);
        $this->flash = 'Akun karyawan dibuat. Kasih email dan password ini ke karyawannya.';

        $this->resetForm();
    }

    public function saveEdit(): void
    {
        abort_if($this->editingId === null, 404);

        $user = User::where('role', User::ROLE_KARYAWAN)->findOrFail($this->editingId);
        $validated = $this->validate([
            'editName' => ['required', 'string', 'max:255'],
            'editEmail' => [
                'required', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'editPhone' => ['nullable', 'string', 'max:30'],
            'editPassword' => ['nullable', 'string', 'min:8'],
            'editOutlet' => ['required', 'string', Rule::in(Outlet::activeNames())],
            'editIsActive' => ['required', 'boolean'],
        ], [], [
            'editName' => 'nama', 'editEmail' => 'email', 'editPhone' => 'nomor telepon',
            'editPassword' => 'password', 'editOutlet' => 'outlet', 'editIsActive' => 'status',
        ]);

        $attributes = [
            'name' => $validated['editName'],
            'email' => $validated['editEmail'],
            'phone' => $validated['editPhone'] === '' || $validated['editPhone'] === null ? null : $validated['editPhone'],
            'outlet' => $validated['editOutlet'],
            'is_active' => $validated['editIsActive'],
        ];
        $password = $validated['editPassword'] ?? '';

        if ($password !== '') {
            $attributes['password'] = $password;
        }

        $user->update($attributes);
        $this->flash = 'Data karyawan diperbarui.';
        $this->cancelEdit();
    }

    // ── Pengaturan shift ───────────────────────────────────────────────────

    private function loadShiftForm(): void
    {
        $this->shiftForm = Shift::aktif()
            ->mapWithKeys(fn (Shift $shift) => [$shift->id => [
                'jam' => $shift->jamMasukSingkat(),
                'toleransi' => $shift->toleransi_menit,
            ]])
            ->all();
    }

    public function saveShifts(): void
    {
        $this->validate([
            'shiftForm.*.jam' => ['required', 'date_format:H:i'],
            'shiftForm.*.toleransi' => ['required', 'integer', 'min:0', 'max:240'],
        ], [], [
            'shiftForm.*.jam' => 'jam masuk',
            'shiftForm.*.toleransi' => 'toleransi',
        ]);

        foreach (Shift::aktif() as $shift) {
            if (! isset($this->shiftForm[$shift->id])) {
                continue;
            }

            $shift->update([
                'jam_masuk' => $this->shiftForm[$shift->id]['jam'],
                'toleransi_menit' => (int) $this->shiftForm[$shift->id]['toleransi'],
            ]);
        }

        $this->loadShiftForm();
        $this->flash = 'Jam shift diperbarui. Berlaku untuk absen setelah ini; catatan telat yang lama tidak dihitung ulang.';
    }
}; ?>

<div class="ab">
    <style>
        /* Padding dan border ikut lebar, supaya kotak 100% tidak jebol keluar kartu. */
        .ab, .ab *, .ab *::before, .ab *::after{box-sizing:border-box}
        .ab{--ink:#2D1B3D;--muted:#7A608C;--line:#F2DCEB;--pink:#E8458A;--ok:#1E8E5A;--ok-bg:#E3F7EF;
            --bad:#B3203F;--bad-bg:#FDE7EC;--warn:#B76200;--warn-bg:#FFF1DE;--off:#8A8496;--off-bg:#F0EEF3;
            font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color:var(--ink)}
        .ab-card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px;margin-bottom:16px}
        .ab-h{margin:0 0 4px;font-size:17px;font-weight:800}
        .ab-h + .ab-hint{margin-top:2px}
        .ab-hint{margin:0 0 14px;color:var(--muted);font-size:13px;line-height:1.5}
        .ab-row{display:flex;flex-wrap:wrap;gap:12px}
        .ab-f{display:flex;flex-direction:column;gap:5px;min-width:150px;flex:1}
        .ab-f label{font-size:12px;color:var(--muted);font-weight:600}
        .ab-f input,.ab-f select{padding:9px 11px;border:1px solid var(--line);border-radius:10px;
            font-size:14px;font-family:inherit;color:var(--ink);background:#fff;min-width:0}
        .ab-f input:focus,.ab-f select:focus{outline:2px solid #F9D4E5;border-color:var(--pink)}
        .ab-err{color:var(--bad);font-size:12px}
        .ab-btn{padding:10px 18px;border:0;border-radius:99px;background:var(--pink);color:#fff;
            font-size:14px;font-weight:700;font-family:inherit;cursor:pointer}
        .ab-btn.ghost{background:#fff;color:var(--ink);border:1px solid var(--line)}
        .ab-btn:disabled{opacity:.55;cursor:not-allowed}
        .ab-acts{display:flex;gap:8px;margin-top:16px}
        .ab-note{padding:12px 14px;border-radius:10px;background:var(--ok-bg);color:var(--ok);
            border:1px solid #A7E8CC;font-size:14px;margin-bottom:16px;line-height:1.5}
        .ab-scroll{overflow-x:auto;margin:0 -18px -18px;padding:0 18px 18px}
        .ab-t{width:100%;border-collapse:collapse;font-size:14px}
        .ab-t th{text-align:left;padding:9px 10px;border-bottom:1px solid var(--line);white-space:nowrap;
            font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);font-weight:700}
        .ab-t td{padding:11px 10px;border-bottom:1px solid #FBF4F8;vertical-align:middle}
        .ab-t tr:last-child td{border-bottom:0}
        .ab-t .num{font-variant-numeric:tabular-nums}
        .ab-name{font-weight:700}
        .ab-mail{color:var(--muted);font-size:12px}
        .ab-tag{display:inline-block;padding:3px 9px;border-radius:99px;font-size:11px;font-weight:700;white-space:nowrap}
        .ab-tag.off{background:var(--off-bg);color:var(--off)}
        .ab-tag.open{background:var(--warn-bg);color:var(--warn)}
        .ab-tag.shift{background:#F4EEFB;color:#5B3FD1;margin:0 4px 4px 0}
        .ab-catatan{display:inline-block;max-width:240px;font-size:12px;color:var(--muted);
            white-space:normal;word-break:break-word}
        .ab-late{color:var(--bad);font-weight:700}
        .ab-dim{color:var(--muted)}
        .ab-thumb{width:34px;height:34px;object-fit:cover;border-radius:8px;border:1px solid var(--line);display:block}
        .ab-thumbs{display:flex;gap:5px}
        .ab-empty{padding:26px;text-align:center;color:var(--muted)}
        .ab-t a{color:var(--pink);font-weight:600}
        .ab-shifts{display:flex;flex-wrap:wrap;gap:12px}
        .ab-shift{flex:1;min-width:210px;border:1px solid var(--line);border-radius:12px;padding:14px;background:#FFFCFD}
        .ab-shift b{display:block;margin-bottom:10px;font-size:15px}
        .ab-chk{display:flex;align-items:center;gap:7px;font-size:14px;font-weight:600;padding-top:18px}
        .ab-chk input{width:17px;height:17px;accent-color:var(--pink)}
        .ic{width:18px;height:18px;flex:none;fill:none;stroke:currentColor;stroke-width:2;
            stroke-linecap:round;stroke-linejoin:round}
        .ic-sm{width:15px;height:15px}
        .ab-h{display:flex;align-items:center;gap:8px}
        .ab-h .ic{color:var(--pink)}
        .ab-note{display:flex;align-items:flex-start;gap:9px}
        .ab-note .ic{margin-top:1px}
        .ab-link{display:inline-flex;align-items:center;gap:4px;text-decoration:none}
        .ab-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px}
        .ab [x-cloak]{display:none!important}
        @media (max-width:640px){
            .ab-f{min-width:100%}
            .ab-card{padding:14px}
            .ab-scroll{margin:0 -14px -14px;padding:0 14px 14px}
        }
    </style>

    @include('attendance.partials.icons')

    @if ($flash)
        <div class="ab-note">
            <svg class="ic"><use href="#ic-cek"/></svg>
            <span>{{ $flash }}</span>
        </div>
    @endif

    {{-- ── Filter ──────────────────────────────────────────────────────── --}}
    <div class="ab-card">
        <div class="ab-row" style="align-items:flex-end">
            <div class="ab-f">
                <label for="ab-from">Dari</label>
                <input id="ab-from" type="date" wire:model.live="from">
            </div>
            <div class="ab-f">
                <label for="ab-to">Sampai</label>
                <input id="ab-to" type="date" wire:model.live="to">
            </div>
            <div class="ab-f">
                <label for="ab-outlet">Outlet</label>
                <select id="ab-outlet" wire:model.live="outletFilter">
                    <option value="all">Semua outlet</option>
                    @foreach ($this->outletFilters() as $o)
                        <option value="{{ $o }}">{{ $o }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ab-f" style="flex:0">
                <label>&nbsp;</label>
                <a class="ab-btn" style="text-decoration:none"
                   href="{{ route('attendance.export', ['from' => $from, 'to' => $to, 'outlet' => $outletFilter]) }}">
                    <svg class="ic"><use href="#ic-unduh"/></svg> Unduh CSV
                </a>
            </div>
        </div>
    </div>

    {{-- ── Statistik ───────────────────────────────────────────────────── --}}
    <div class="ab-card">
        <h2 class="ab-h"><svg class="ic"><use href="#ic-orang"/></svg> Rekap per karyawan</h2>
        <p class="ab-hint">Rentang tanggal mengikuti filter di atas.</p>

        <div class="ab-scroll">
            <table class="ab-t">
                <thead>
                    <tr>
                        <th>Nama</th><th>No. Telepon</th><th>Outlet</th><th>Shift</th>
                        <th>Hari</th><th>Jam Kerja</th><th>Telat</th><th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->stats() as $row)
                        <tr>
                            <td>
                                <div class="ab-name">{{ $row['user']->name }}</div>
                                <div class="ab-mail">{{ $row['user']->email }}</div>
                                @unless ($row['user']->is_active)
                                    <span class="ab-tag off">nonaktif</span>
                                @endunless
                                @if ($row['open'] > 0)
                                    <span class="ab-tag open">{{ $row['open'] }} belum pulang</span>
                                @endif
                            </td>
                            <td>{{ $row['user']->phone ?: '—' }}</td>
                            <td>{{ $row['user']->outlet }}</td>
                            <td>
                                @forelse ($row['shifts'] as $namaShift => $jumlah)
                                    <span class="ab-tag shift">{{ $jumlah }}&times; {{ $namaShift }}</span>
                                @empty
                                    <span class="ab-dim">&mdash;</span>
                                @endforelse
                            </td>
                            <td class="num">{{ $row['days'] }}</td>
                            <td class="num">{{ intdiv($row['minutes'], 60) }}j {{ $row['minutes'] % 60 }}m</td>
                            <td class="num">
                                @if ($row['late_count'] > 0)
                                    <span class="ab-late">{{ $row['late_count'] }}&times; &middot; {{ $row['late_minutes'] }} mnt</span>
                                @else
                                    <span class="ab-dim">&mdash;</span>
                                @endif
                            </td>
                            <td style="text-align:right">
                                <button class="ab-btn ghost" wire:click="edit({{ $row['user']->id }})"
                                        x-on:click="$dispatch('employee-edit-open')">Ubah</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="ab-empty">Belum ada karyawan di filter ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="ab-card" x-data="{ open: false }"
         x-on:employee-edit-open.window="open = true"
         x-on:employee-edit-closed.window="open = false"
         x-show="open" x-cloak>
        <h2 class="ab-h"><svg class="ic"><use href="#ic-orang"/></svg> Ubah akun karyawan</h2>
        <p class="ab-hint">Perbarui data karyawan. Kosongkan password jika tidak ingin menggantinya.</p>

        <div class="ab-row">
            <div class="ab-f">
                <label for="ab-edit-name">Nama</label>
                <input id="ab-edit-name" type="text" wire:model="editName" placeholder="Budi">
                @error('editName') <span class="ab-err">{{ $message }}</span> @enderror
            </div>
            <div class="ab-f">
                <label for="ab-edit-email">Email</label>
                <input id="ab-edit-email" type="email" wire:model="editEmail" placeholder="budi@neophoto.id">
                @error('editEmail') <span class="ab-err">{{ $message }}</span> @enderror
            </div>
            <div class="ab-f">
                <label for="ab-edit-phone">Nomor telepon</label>
                <input id="ab-edit-phone" type="tel" maxlength="30" wire:model="editPhone"
                       placeholder="08xxxxxxxxxx" autocomplete="tel">
                @error('editPhone') <span class="ab-err">{{ $message }}</span> @enderror
            </div>
        </div>

        <div class="ab-row" style="margin-top:12px">
            <div class="ab-f">
                <label for="ab-edit-password">Password (isi kalau mau diganti)</label>
                <input id="ab-edit-password" type="password" wire:model="editPassword"
                       placeholder="min. 8 karakter" autocomplete="new-password">
                @error('editPassword') <span class="ab-err">{{ $message }}</span> @enderror
            </div>
            <div class="ab-f">
                <label for="ab-edit-out">Outlet</label>
                <select id="ab-edit-out" wire:model="editOutlet">
                    @foreach ($this->outletChoices() as $o)
                        <option value="{{ $o }}">{{ $o }}</option>
                    @endforeach
                </select>
                @error('editOutlet') <span class="ab-err">{{ $message }}</span> @enderror
            </div>
            <div class="ab-f">
                <label class="ab-chk">
                    <input type="checkbox" wire:model="editIsActive">
                    <span>Aktif</span>
                </label>
                @error('editIsActive') <span class="ab-err">{{ $message }}</span> @enderror
            </div>
        </div>

        <div class="ab-acts">
            <button class="ab-btn" wire:click="saveEdit" wire:loading.attr="disabled">Simpan Perubahan</button>
            <button class="ab-btn ghost" wire:click="cancelEdit"
                    x-on:click="$dispatch('employee-edit-closed')">Batal</button>
        </div>
    </div>

    {{-- ── Jam shift ───────────────────────────────────────────────────── --}}
    <div class="ab-card">
        <h2 class="ab-h"><svg class="ic"><use href="#ic-jam"/></svg> Jam shift</h2>
        <p class="ab-hint">
            Diatur di sini sekali, berlaku untuk semua karyawan di shift itu. Toleransi adalah
            menit kelonggaran sebelum absen dihitung telat.
        </p>

        <div class="ab-shifts">
            @foreach ($this->shifts() as $shift)
                <div class="ab-shift">
                    <b>{{ $shift->nama }}</b>
                    <div class="ab-row">
                        <div class="ab-f">
                            <label for="ab-jam-{{ $shift->id }}">Jam masuk</label>
                            <input id="ab-jam-{{ $shift->id }}" type="time"
                                   wire:model="shiftForm.{{ $shift->id }}.jam">
                            @error('shiftForm.'.$shift->id.'.jam')
                                <span class="ab-err">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="ab-f">
                            <label for="ab-tol-{{ $shift->id }}">Toleransi (menit)</label>
                            <input id="ab-tol-{{ $shift->id }}" type="number" min="0" max="240"
                                   wire:model="shiftForm.{{ $shift->id }}.toleransi">
                            @error('shiftForm.'.$shift->id.'.toleransi')
                                <span class="ab-err">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="ab-acts">
            <button class="ab-btn" wire:click="saveShifts" wire:loading.attr="disabled">Simpan Jam Shift</button>
        </div>
    </div>

    {{-- ── Form akun karyawan ──────────────────────────────────────────── --}}
    <div class="ab-card">
        <h2 class="ab-h"><svg class="ic"><use href="#ic-orang"/></svg> Tambah akun karyawan</h2>
        <p class="ab-hint">
            Karyawan login di <strong>/absen</strong> pakai email dan password ini. Akun karyawan tidak
            bisa membuka halaman produk atau penjualan. Shift tidak diatur di sini: karyawan sendiri
            yang memilih pagi atau siang setiap kali absen masuk.
        </p>

        <div class="ab-row">
            <div class="ab-f">
                <label for="ab-name">Nama</label>
                <input id="ab-name" type="text" wire:model="name" placeholder="Budi">
                @error('name') <span class="ab-err">{{ $message }}</span> @enderror
            </div>
            <div class="ab-f">
                <label for="ab-email">Email</label>
                <input id="ab-email" type="email" wire:model="email" placeholder="budi@neophoto.id">
                @error('email') <span class="ab-err">{{ $message }}</span> @enderror
            </div>
            <div class="ab-f">
                <label for="ab-pass">Password</label>
                <input id="ab-pass" type="text" wire:model="password" placeholder="min. 8 karakter">
                @error('password') <span class="ab-err">{{ $message }}</span> @enderror
            </div>
        </div>

        <div class="ab-row" style="margin-top:12px">
            <div class="ab-f">
                <label for="ab-phone">Nomor telepon</label>
                <input id="ab-phone" type="tel" maxlength="30" wire:model="phone"
                       placeholder="08xxxxxxxxxx" autocomplete="tel">
                @error('phone') <span class="ab-err">{{ $message }}</span> @enderror
            </div>
            <div class="ab-f">
                <label for="ab-out">Outlet</label>
                <select id="ab-out" wire:model="outlet">
                    @foreach ($this->outletChoices() as $o)
                        <option value="{{ $o }}">{{ $o }}</option>
                    @endforeach
                </select>
                @error('outlet') <span class="ab-err">{{ $message }}</span> @enderror
            </div>
            <div class="ab-f">
                <label class="ab-chk">
                    <input type="checkbox" wire:model="isActive">
                    <span>Aktif</span>
                </label>
            </div>
        </div>

        <div class="ab-acts">
            <button class="ab-btn" wire:click="save" wire:loading.attr="disabled">
                Tambah Karyawan
            </button>
        </div>
    </div>

    {{-- ── Riwayat absen ───────────────────────────────────────────────── --}}
    <div class="ab-card">
        <h2 class="ab-h"><svg class="ic"><use href="#ic-daftar"/></svg> Riwayat absen</h2>
        <p class="ab-hint">100 sesi terakhir di rentang tanggal yang dipilih.</p>

        <div class="ab-scroll">
            <table class="ab-t">
                <thead>
                    <tr>
                        <th>Tanggal</th><th>Nama</th><th>Outlet</th><th>Shift</th>
                        <th>Masuk</th><th>Pulang</th><th>Durasi</th><th>Foto</th><th>Lokasi</th>
                        <th>Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->recent() as $row)
                        @php($menit = $row->workedMinutes())
                        <tr>
                            <td class="num">{{ $row->clock_in_at->format('d/m/y') }}</td>
                            <td class="ab-name">{{ $row->user->name ?? '—' }}</td>
                            <td>{{ $row->outlet ?? '—' }}</td>
                            <td>
                                @if ($row->shift)
                                    <span class="ab-tag shift">{{ $row->shift->nama }}</span>
                                @else
                                    <span class="ab-dim">&mdash;</span>
                                @endif
                            </td>
                            <td class="num">
                                {{ $row->clock_in_at->format('H:i') }}
                                @if ($row->late_minutes)
                                    <span class="ab-late">+{{ $row->late_minutes }}m</span>
                                @endif
                            </td>
                            <td class="num">{{ $row->clock_out_at?->format('H:i') ?? '—' }}</td>
                            <td class="num" style="white-space:nowrap">{{ $menit === null ? '—' : intdiv($menit, 60).'j '.($menit % 60).'m' }}</td>
                            <td>
                                <div class="ab-thumbs">
                                    @foreach (['in', 'break_out', 'break_in', 'out'] as $which)
                                        @if ($row->hasPhoto($which))
                                            <a href="{{ $row->photoUrl($which) }}"
                                               target="_blank" rel="noopener"
                                               title="Foto {{ match ($which) { 'in' => 'Absen 1. Clock In', 'break_out' => 'Absen 2. Break Time Out', 'break_in' => 'Absen 3. Break Time In', 'out' => 'Absen 4. Clock Out' } }}">
                                                <img class="ab-thumb" loading="lazy"
                                                     src="{{ $row->photoUrl($which) }}"
                                                     alt="Foto absen {{ $which }}">
                                            </a>
                                        @endif
                                    @endforeach
                                    @if (! $row->hasPhoto('in') && ! $row->hasPhoto('break_out') && ! $row->hasPhoto('break_in') && ! $row->hasPhoto('out'))
                                        <span class="ab-dim">&mdash;</span>
                                    @endif
                                </div>
                            </td>
                            <td>
                                @if ($row->mapsUrl('in'))
                                    <a class="ab-link" href="{{ $row->mapsUrl('in') }}" target="_blank" rel="noopener">
                                        <svg class="ic ic-sm"><use href="#ic-lokasi"/></svg> masuk
                                    </a>
                                @endif
                                @if ($row->mapsUrl('out'))
                                    <a class="ab-link" href="{{ $row->mapsUrl('out') }}" target="_blank" rel="noopener">
                                        <svg class="ic ic-sm"><use href="#ic-lokasi"/></svg> pulang
                                    </a>
                                @endif
                                @if (! $row->mapsUrl('in') && ! $row->mapsUrl('out'))
                                    <span class="ab-dim">tanpa GPS</span>
                                @endif
                            </td>
                            <td>
                                @if ($row->clock_out_note)
                                    <span class="ab-catatan">{{ $row->clock_out_note }}</span>
                                @else
                                    <span class="ab-dim">&mdash;</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="ab-empty">Belum ada absen di rentang ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
