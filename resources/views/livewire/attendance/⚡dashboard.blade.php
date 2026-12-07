<?php

use App\Models\Attendance;
use App\Models\Employee;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Livewire\Component;

new class extends Component
{
    public string $from = '';

    public string $to = '';

    public string $outletFilter = 'all';

    // ── Form karyawan ──────────────────────────────────────────────────────
    public ?int $editingId = null;

    public string $name = '';

    public string $outlet = '';

    public string $shiftStart = '';

    public int $tolerance = 0;

    public bool $isActive = true;

    public string $pin = '';

    public string $flash = '';

    public function mount(): void
    {
        $this->from = Carbon::now()->startOfMonth()->format('Y-m-d');
        $this->to = Carbon::now()->format('Y-m-d');
    }

    /** @return array<int, string> */
    public function outlets(): array
    {
        return Employee::query()->distinct()->orderBy('outlet')->pluck('outlet')->all();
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

        $employees = Employee::query()
            ->when($this->outletFilter !== 'all', fn ($q) => $q->where('outlet', $this->outletFilter))
            ->orderBy('outlet')->orderBy('name')
            ->get();

        $rows = Attendance::query()
            ->whereIn('employee_id', $employees->pluck('id'))
            ->whereBetween('clock_in_at', [$from, $to])
            ->get()
            ->groupBy('employee_id');

        return $employees->map(function (Employee $employee) use ($rows): array {
            $sessions = $rows->get($employee->id, collect());
            $workedMinutes = $sessions->sum(fn (Attendance $a): int => $a->workedMinutes() ?? 0);
            $lateSessions = $sessions->filter(fn (Attendance $a): bool => ($a->late_minutes ?? 0) > 0);

            return [
                'employee' => $employee,
                'days' => $sessions->pluck('clock_in_at')->map->format('Y-m-d')->unique()->count(),
                'hours' => round($workedMinutes / 60, 1),
                'late_count' => $lateSessions->count(),
                'late_minutes' => (int) $lateSessions->sum('late_minutes'),
                'open' => $sessions->whereNull('clock_out_at')->count(),
            ];
        })->all();
    }

    /** @return \Illuminate\Support\Collection<int, Attendance> */
    public function recent()
    {
        $from = Carbon::parse($this->from)->startOfDay();
        $to = Carbon::parse($this->to)->endOfDay();

        return Attendance::query()
            ->with('employee:id,name,outlet')
            ->whereBetween('clock_in_at', [$from, $to])
            ->when($this->outletFilter !== 'all', fn ($q) => $q->whereHas(
                'employee',
                fn ($e) => $e->where('outlet', $this->outletFilter)
            ))
            ->latest('clock_in_at')
            ->limit(100)
            ->get();
    }

    public function edit(int $id): void
    {
        $employee = Employee::findOrFail($id);

        $this->editingId = $employee->id;
        $this->name = $employee->name;
        $this->outlet = $employee->outlet;
        $this->shiftStart = $employee->shift_start ? substr((string) $employee->shift_start, 0, 5) : '';
        $this->tolerance = $employee->late_tolerance_minutes;
        $this->isActive = $employee->is_active;
        $this->pin = '';
        $this->flash = '';
    }

    public function resetForm(): void
    {
        $this->reset('editingId', 'name', 'outlet', 'shiftStart', 'tolerance', 'isActive', 'pin');
        $this->isActive = true;
        $this->resetErrorBag();
    }

    public function save(): void
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'outlet' => ['required', 'string', 'max:255'],
            'shiftStart' => ['nullable', 'date_format:H:i'],
            'tolerance' => ['required', 'integer', 'min:0', 'max:240'],
            // PIN wajib untuk karyawan baru, opsional saat mengedit.
            'pin' => [$this->editingId === null ? 'required' : 'nullable', 'digits:6'],
        ];

        $validated = $this->validate($rules, [], [
            'name' => 'nama', 'outlet' => 'outlet', 'shiftStart' => 'jam masuk',
            'tolerance' => 'toleransi', 'pin' => 'PIN',
        ]);

        $attributes = [
            'name' => $validated['name'],
            'outlet' => $validated['outlet'],
            'shift_start' => $validated['shiftStart'] !== '' ? $validated['shiftStart'] : null,
            'late_tolerance_minutes' => $validated['tolerance'],
            'is_active' => $this->isActive,
        ];

        if ($validated['pin'] !== '') {
            $attributes['pin_hash'] = Hash::make($validated['pin']);
        }

        if ($this->editingId === null) {
            Employee::create($attributes);
            $this->flash = 'Karyawan ditambahkan.';
        } else {
            Employee::findOrFail($this->editingId)->update($attributes);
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
                        @foreach ($this->outlets() as $o)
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
                            <th>Total Jam</th><th>Telat</th><th>Jam Masuk</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->stats() as $row)
                            <tr>
                                <td>
                                    {{ $row['employee']->name }}
                                    @unless ($row['employee']->is_active)
                                        <span class="badge bg-secondary">nonaktif</span>
                                    @endunless
                                    @if ($row['open'] > 0)
                                        <span class="badge bg-warning text-dark">{{ $row['open'] }} belum pulang</span>
                                    @endif
                                </td>
                                <td>{{ $row['employee']->outlet }}</td>
                                <td>{{ $row['days'] }}</td>
                                <td>{{ $row['hours'] }}</td>
                                <td>
                                    @if ($row['late_count'] > 0)
                                        <span class="text-danger">{{ $row['late_count'] }}x ({{ $row['late_minutes'] }} mnt)</span>
                                    @else
                                        &mdash;
                                    @endif
                                </td>
                                <td>
                                    {{ $row['employee']->shift_start
                                        ? substr((string) $row['employee']->shift_start, 0, 5)
                                        : 'belum diatur' }}
                                    <button class="btn btn-link btn-sm p-0 ms-1"
                                            wire:click="edit({{ $row['employee']->id }})">ubah</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted">Belum ada karyawan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Form karyawan --}}
    <div class="card mb-4">
        <div class="card-body">
            <h5 class="card-title">{{ $editingId ? 'Ubah Karyawan' : 'Tambah Karyawan' }}</h5>
            <div class="row g-3">
                <div class="col-sm-4">
                    <label class="form-label small">Nama</label>
                    <input type="text" class="form-control" wire:model="name">
                    @error('name') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="col-sm-3">
                    <label class="form-label small">Outlet</label>
                    <input type="text" class="form-control" wire:model="outlet" placeholder="Blok-M">
                    @error('outlet') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="col-sm-2">
                    <label class="form-label small">Jam masuk</label>
                    <input type="time" class="form-control" wire:model="shiftStart">
                    @error('shiftStart') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="col-sm-3">
                    <label class="form-label small">Toleransi (menit)</label>
                    <input type="number" min="0" max="240" class="form-control" wire:model="tolerance">
                    @error('tolerance') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="col-sm-3">
                    <label class="form-label small">
                        PIN 6 digit {{ $editingId ? '(kosongkan jika tidak diubah)' : '' }}
                    </label>
                    <input type="text" inputmode="numeric" maxlength="6" class="form-control" wire:model="pin">
                    @error('pin') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="col-sm-3 d-flex align-items-end">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="aktif" wire:model="isActive">
                        <label class="form-check-label" for="aktif">Aktif</label>
                    </div>
                </div>
                <div class="col-12">
                    <button class="btn btn-primary" wire:click="save">Simpan</button>
                    @if ($editingId)
                        <button class="btn btn-link" wire:click="resetForm">Batal</button>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Riwayat --}}
    <div class="card">
        <div class="card-body">
            <h5 class="card-title">Riwayat Absen</h5>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Tanggal</th><th>Nama</th><th>Masuk</th>
                            <th>Pulang</th><th>Telat</th><th>Lokasi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->recent() as $row)
                            <tr>
                                <td>{{ $row->clock_in_at->format('d/m/Y') }}</td>
                                <td>{{ $row->employee->name ?? '—' }}</td>
                                <td>{{ $row->clock_in_at->format('H:i') }}</td>
                                <td>
                                    @if ($row->clock_out_at)
                                        {{ $row->clock_out_at->format('H:i') }}
                                    @else
                                        <span class="text-warning">belum</span>
                                    @endif
                                </td>
                                <td>
                                    @if (($row->late_minutes ?? 0) > 0)
                                        <span class="text-danger">{{ $row->late_minutes }} mnt</span>
                                    @else
                                        &mdash;
                                    @endif
                                </td>
                                <td>
                                    @if ($row->mapsUrl('in'))
                                        <a href="{{ $row->mapsUrl('in') }}" target="_blank" rel="noopener">
                                            peta</a>
                                        @if ($row->clock_in_accuracy)
                                            <span class="text-muted small">±{{ $row->clock_in_accuracy }}m</span>
                                        @endif
                                    @else
                                        <span class="text-muted">tanpa GPS</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted">Belum ada data absen.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
