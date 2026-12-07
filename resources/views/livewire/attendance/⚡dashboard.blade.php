<?php

use App\Models\Attendance;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Component;

new class extends Component
{
    public string $from = '';

    public string $to = '';

    public string $outletFilter = 'all';

    // ── Form akun karyawan ─────────────────────────────────────────────────
    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $outlet = '';

    public string $shiftStart = '';

    public int $tolerance = 0;

    public bool $isActive = true;

    public string $flash = '';

    public function mount(): void
    {
        $this->from = Carbon::now()->startOfMonth()->format('Y-m-d');
        $this->to = Carbon::now()->format('Y-m-d');
        $this->outlet = Outlet::activeNames()[0] ?? '';
    }

    /** Outlet yang masih buka, untuk pilihan saat membuat akun karyawan. */
    public function outletChoices(): array
    {
        return Outlet::activeNames();
    }

    /** Outlet untuk filter, termasuk yang sudah tutup supaya riwayat terbaca. */
    public function outletFilters(): array
    {
        return Outlet::allNames();
    }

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
                'hours' => round($workedMinutes / 60, 1),
                'late_count' => $lateSessions->count(),
                'late_minutes' => (int) $lateSessions->sum('late_minutes'),
                'open' => $sessions->whereNull('clock_out_at')->count(),
            ];
        })->all();
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Attendance> */
    public function recent()
    {
        $from = Carbon::parse($this->from)->startOfDay();
        $to = Carbon::parse($this->to)->endOfDay();

        return Attendance::query()
            ->with('user:id,name,outlet')
            ->whereBetween('clock_in_at', [$from, $to])
            ->when($this->outletFilter !== 'all', fn ($q) => $q->where('outlet', $this->outletFilter))
            ->latest('clock_in_at')
            ->limit(100)
            ->get();
    }

    public function edit(int $id): void
    {
        $user = User::where('role', User::ROLE_KARYAWAN)->findOrFail($id);

        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->password = '';
        $this->outlet = $user->outlet ?? '';
        $this->shiftStart = $user->shift_start ? substr((string) $user->shift_start, 0, 5) : '';
        $this->tolerance = (int) $user->late_tolerance_minutes;
        $this->isActive = (bool) $user->is_active;
        $this->flash = '';
        $this->resetErrorBag();
    }

    public function resetForm(): void
    {
        $this->reset('editingId', 'name', 'email', 'password', 'shiftStart', 'tolerance', 'isActive');
        $this->isActive = true;
        $this->outlet = Outlet::activeNames()[0] ?? '';
        $this->resetErrorBag();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($this->editingId),
            ],
            // Password wajib untuk akun baru, opsional saat mengedit.
            'password' => [$this->editingId === null ? 'required' : 'nullable', 'string', 'min:8'],
            'outlet' => ['required', 'string', Rule::in(Outlet::activeNames())],
            'shiftStart' => ['nullable', 'date_format:H:i'],
            'tolerance' => ['required', 'integer', 'min:0', 'max:240'],
        ], [], [
            'name' => 'nama', 'email' => 'email', 'password' => 'password',
            'outlet' => 'outlet', 'shiftStart' => 'jam masuk', 'tolerance' => 'toleransi',
        ]);

        $attributes = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'outlet' => $validated['outlet'],
            'role' => User::ROLE_KARYAWAN,
            'shift_start' => $validated['shiftStart'] !== '' ? $validated['shiftStart'] : null,
            'late_tolerance_minutes' => $validated['tolerance'],
            'is_active' => $this->isActive,
        ];

        if ($validated['password'] !== '') {
            $attributes['password'] = $validated['password'];
        }

        if ($this->editingId === null) {
            User::create($attributes);
            $this->flash = 'Akun karyawan dibuat. Kasih email dan password ini ke karyawannya.';
        } else {
            User::where('role', User::ROLE_KARYAWAN)->findOrFail($this->editingId)->update($attributes);
            $this->flash = 'Data karyawan diperbarui.';
        }

        $this->resetForm();
    }
}; ?>

<div>
    @if ($flash)
        <div class="alert alert-success">{{ $flash }}</div>
    @endif

    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h3 class="mb-0">Absensi Karyawan</h3>
        <a class="btn btn-sm btn-outline-secondary"
           href="{{ route('attendance.export', ['from' => $from, 'to' => $to, 'outlet' => $outletFilter]) }}">
            <i class="mdi mdi-download"></i> Download CSV
        </a>
    </div>

    {{-- Filter --}}
    <div class="card mb-4">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-sm-3">
                    <label class="form-label small">Dari</label>
                    <input type="date" class="form-control" wire:model.live="from">
                </div>
                <div class="col-sm-3">
                    <label class="form-label small">Sampai</label>
                    <input type="date" class="form-control" wire:model.live="to">
                </div>
                <div class="col-sm-3">
                    <label class="form-label small">Outlet</label>
                    <select class="form-control" wire:model.live="outletFilter">
                        <option value="all">Semua outlet</option>
                        @foreach ($this->outletFilters() as $o)
                            <option value="{{ $o }}">{{ $o }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </div>

    {{-- Statistik --}}
    <div class="card mb-4">
        <div class="card-body">
            <h5 class="card-title">Statistik</h5>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Nama</th><th>Outlet</th><th>Hari Hadir</th>
                            <th>Total Jam</th><th>Telat</th><th>Jam Masuk</th><th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->stats() as $row)
                            <tr>
                                <td>
                                    {{ $row['user']->name }}
                                    <div class="text-muted small">{{ $row['user']->email }}</div>
                                    @unless ($row['user']->is_active)
                                        <span class="badge bg-secondary">nonaktif</span>
                                    @endunless
                                    @if ($row['open'] > 0)
                                        <span class="badge bg-warning text-dark">{{ $row['open'] }} belum pulang</span>
                                    @endif
                                </td>
                                <td>{{ $row['user']->outlet }}</td>
                                <td>{{ $row['days'] }}</td>
                                <td>{{ $row['hours'] }}</td>
                                <td>
                                    @if ($row['late_count'] > 0)
                                        <span class="text-danger">{{ $row['late_count'] }}x ({{ $row['late_minutes'] }} mnt)</span>
                                    @else
                                        <span class="text-muted">&mdash;</span>
                                    @endif
                                </td>
                                <td>
                                    {{ $row['user']->shift_start ? substr((string) $row['user']->shift_start, 0, 5) : '—' }}
                                    @if ($row['user']->late_tolerance_minutes)
                                        <span class="text-muted small">+{{ $row['user']->late_tolerance_minutes }}m</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <button class="btn btn-sm btn-outline-primary"
                                            wire:click="edit({{ $row['user']->id }})">Ubah</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted">Belum ada karyawan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Form akun karyawan --}}
    <div class="card mb-4">
        <div class="card-body">
            <h5 class="card-title">
                {{ $editingId ? 'Ubah Akun Karyawan' : 'Tambah Akun Karyawan' }}
            </h5>
            <p class="text-muted small">
                Karyawan login di <code>/absen</code> dengan email dan password ini. Akun karyawan
                tidak bisa membuka halaman produk atau penjualan.
            </p>

            <div class="row g-3">
                <div class="col-sm-4">
                    <label class="form-label small">Nama</label>
                    <input type="text" class="form-control" wire:model="name" placeholder="Budi">
                    @error('name') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="col-sm-4">
                    <label class="form-label small">Email</label>
                    <input type="email" class="form-control" wire:model="email" placeholder="budi@neophoto.id">
                    @error('email') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="col-sm-4">
                    <label class="form-label small">
                        Password {{ $editingId ? '(isi kalau mau diganti)' : '' }}
                    </label>
                    <input type="text" class="form-control" wire:model="password" placeholder="min. 8 karakter">
                    @error('password') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="col-sm-3">
                    <label class="form-label small">Outlet</label>
                    <select class="form-control" wire:model="outlet">
                        @foreach ($this->outletChoices() as $o)
                            <option value="{{ $o }}">{{ $o }}</option>
                        @endforeach
                    </select>
                    @error('outlet') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="col-sm-3">
                    <label class="form-label small">Jam Masuk</label>
                    <input type="time" class="form-control" wire:model="shiftStart">
                    @error('shiftStart') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="col-sm-3">
                    <label class="form-label small">Toleransi (menit)</label>
                    <input type="number" min="0" max="240" class="form-control" wire:model="tolerance">
                    @error('tolerance') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="col-sm-3 d-flex align-items-end">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="isActive" wire:model="isActive">
                        <label class="form-check-label" for="isActive">Aktif</label>
                    </div>
                </div>
            </div>

            <div class="mt-3 d-flex gap-2">
                <button class="btn btn-primary" wire:click="save" wire:loading.attr="disabled">
                    {{ $editingId ? 'Simpan Perubahan' : 'Tambah Karyawan' }}
                </button>
                @if ($editingId)
                    <button class="btn btn-outline-secondary" wire:click="resetForm">Batal</button>
                @endif
            </div>
        </div>
    </div>

    {{-- Riwayat absen --}}
    <div class="card">
        <div class="card-body">
            <h5 class="card-title">Riwayat Absen</h5>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Tanggal</th><th>Nama</th><th>Outlet</th>
                            <th>Masuk</th><th>Pulang</th><th>Durasi</th><th>Foto</th><th>Lokasi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->recent() as $row)
                            @php($menit = $row->workedMinutes())
                            <tr>
                                <td>{{ $row->clock_in_at->format('d/m/Y') }}</td>
                                <td>{{ $row->user->name ?? '—' }}</td>
                                <td>{{ $row->outlet ?? '—' }}</td>
                                <td>
                                    {{ $row->clock_in_at->format('H:i') }}
                                    @if ($row->late_minutes)
                                        <span class="text-danger small">+{{ $row->late_minutes }}m</span>
                                    @endif
                                </td>
                                <td>
                                    {{ $row->clock_out_at?->format('H:i')
                                        ?? '—' }}
                                </td>
                                <td>{{ $menit === null ? '—' : intdiv($menit, 60).'j '.($menit % 60).'m' }}</td>
                                <td class="text-nowrap">
                                    @if ($row->hasPhoto('in'))
                                        <a href="{{ route('attendance.photo', [$row, 'in']) }}" target="_blank" rel="noopener">
                                            <img src="{{ route('attendance.photo', [$row, 'in']) }}" alt="Foto masuk"
                                                 width="36" height="36" loading="lazy"
                                                 style="object-fit:cover;border-radius:6px">
                                        </a>
                                    @endif
                                    @if ($row->hasPhoto('out'))
                                        <a href="{{ route('attendance.photo', [$row, 'out']) }}" target="_blank" rel="noopener">
                                            <img src="{{ route('attendance.photo', [$row, 'out']) }}" alt="Foto pulang"
                                                 width="36" height="36" loading="lazy"
                                                 style="object-fit:cover;border-radius:6px">
                                        </a>
                                    @endif
                                    @if (! $row->hasPhoto('in') && ! $row->hasPhoto('out'))
                                        <span class="text-muted">&mdash;</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($row->mapsUrl('in'))
                                        <a href="{{ $row->mapsUrl('in') }}" target="_blank" rel="noopener">masuk</a>
                                    @endif
                                    @if ($row->mapsUrl('out'))
                                        &middot;
                                        <a href="{{ $row->mapsUrl('out') }}" target="_blank" rel="noopener">pulang</a>
                                    @endif
                                    @if (! $row->mapsUrl('in') && ! $row->mapsUrl('out'))
                                        <span class="text-muted">tanpa GPS</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted">Belum ada absen di rentang ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
