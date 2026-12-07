<?php

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(function () {
    RateLimiter::clear('absen-pin:1');

    $this->employee = Employee::factory()
        ->withPin('123456')
        ->create(['name' => 'Budi', 'outlet' => 'Blok-M']);
});

test('karyawan absen masuk dan lokasinya tersimpan', function () {
    Livewire::test('attendance.⚡absen')
        ->set('outlet', 'Blok-M')
        ->set('employeeId', $this->employee->id)
        ->set('pin', '123456')
        ->call('setPosition', -6.2443, 106.8003, 15)
        ->call('submit')
        ->assertSet('resultKind', 'success');

    $row = Attendance::firstOrFail();

    expect($row->employee_id)->toBe($this->employee->id);
    expect((float) $row->clock_in_lat)->toBe(-6.2443);
    expect((float) $row->clock_in_lng)->toBe(106.8003);
    expect($row->clock_in_accuracy)->toBe(15);
    expect($row->clock_out_at)->toBeNull();
});

test('absen kedua pada hari yang sama tercatat sebagai pulang', function () {
    $component = Livewire::test('attendance.⚡absen')
        ->set('outlet', 'Blok-M')
        ->set('employeeId', $this->employee->id)
        ->set('pin', '123456')
        ->call('submit');

    $component->set('employeeId', $this->employee->id)
        ->set('pin', '123456')
        ->call('setPosition', -6.2500, 106.8100, 30)
        ->call('submit')
        ->assertSet('resultKind', 'success');

    expect(Attendance::count())->toBe(1);

    $row = Attendance::firstOrFail();
    expect($row->clock_out_at)->not->toBeNull();
    expect((float) $row->clock_out_lat)->toBe(-6.25);
});

test('PIN salah ditolak dan tidak membuat baris absen', function () {
    Livewire::test('attendance.⚡absen')
        ->set('outlet', 'Blok-M')
        ->set('employeeId', $this->employee->id)
        ->set('pin', '999999')
        ->call('submit')
        ->assertSet('resultKind', 'error');

    expect(Attendance::count())->toBe(0);
});

test('PIN dikunci setelah lima kali salah', function () {
    $component = Livewire::test('attendance.⚡absen')
        ->set('outlet', 'Blok-M')
        ->set('employeeId', $this->employee->id);

    foreach (range(1, 5) as $ignored) {
        $component->set('pin', '999999')->call('submit');
    }

    // PIN yang benar pun harus ditolak selama masih terkunci.
    $component->set('pin', '123456')->call('submit');

    expect(Attendance::count())->toBe(0);
    expect($component->get('resultMessage'))->toContain('Terlalu banyak percobaan');
});

test('karyawan nonaktif tidak bisa absen', function () {
    $inactive = Employee::factory()->withPin('123456')->inactive()
        ->create(['outlet' => 'Blok-M']);

    Livewire::test('attendance.⚡absen')
        ->set('outlet', 'Blok-M')
        ->set('employeeId', $inactive->id)
        ->set('pin', '123456')
        ->call('submit')
        ->assertSet('resultKind', 'error');

    expect(Attendance::count())->toBe(0);
});

test('keterlambatan dihitung dari jam masuk dan toleransi', function () {
    $employee = Employee::factory()->withPin('123456')
        ->shiftStartingAt('09:00', 10)
        ->create(['outlet' => 'Neo Soho']);

    Carbon::setTestNow(Carbon::parse('2026-12-07 09:25:00'));

    Livewire::test('attendance.⚡absen')
        ->set('outlet', 'Neo Soho')
        ->set('employeeId', $employee->id)
        ->set('pin', '123456')
        ->call('submit');

    expect(Attendance::firstOrFail()->late_minutes)->toBe(15);

    Carbon::setTestNow();
});

test('absen tetap tersimpan walau GPS ditolak', function () {
    Livewire::test('attendance.⚡absen')
        ->set('outlet', 'Blok-M')
        ->set('employeeId', $this->employee->id)
        ->set('pin', '123456')
        ->call('setGeoDenied')
        ->call('submit')
        ->assertSet('resultKind', 'success');

    $row = Attendance::firstOrFail();
    expect($row->clock_in_lat)->toBeNull();
});

test('sesi yang terlupa kemarin tidak ditutup oleh absen hari ini', function () {
    Attendance::factory()->create([
        'employee_id' => $this->employee->id,
        'clock_in_at' => Carbon::now()->subDays(1),
        'clock_out_at' => null,
    ]);

    Livewire::test('attendance.⚡absen')
        ->set('outlet', 'Blok-M')
        ->set('employeeId', $this->employee->id)
        ->set('pin', '123456')
        ->call('submit')
        ->assertSet('resultKind', 'success');

    // Baris kemarin dibiarkan terbuka, absen hari ini jadi baris baru.
    expect(Attendance::count())->toBe(2);
    expect(Attendance::whereNull('clock_out_at')->count())->toBe(2);
});

test('dashboard absensi hanya untuk staf admin', function () {
    $this->get('/dashboard/absensi')->assertRedirect('/login');

    $this->actingAs(User::factory()->create(['outlet' => 'Blok-M']))
        ->get('/dashboard/absensi')->assertRedirect('/login');

    $this->actingAs(User::factory()->create(['outlet' => 'admin']))
        ->get('/dashboard/absensi')->assertOk();
});

test('export CSV memuat waktu dan koordinat', function () {
    Attendance::factory()->create([
        'employee_id' => $this->employee->id,
        'clock_in_at' => Carbon::now()->startOfDay()->addHours(9),
        'clock_out_at' => Carbon::now()->startOfDay()->addHours(17),
        'clock_out_lat' => -6.2443,
        'clock_out_lng' => 106.8003,
    ]);

    $response = $this->actingAs(User::factory()->create(['outlet' => 'admin']))
        ->get(route('attendance.export'));

    $response->assertOk();
    $response->assertHeader('content-type', 'text/csv; charset=UTF-8');

    $csv = $response->streamedContent();

    expect($csv)->toContain('Budi');
    expect($csv)->toContain('Blok-M');
    expect($csv)->toContain('https://www.google.com/maps?q=');
    expect($csv)->toContain('Lama Kerja (jam)');
});

test('admin bisa menambah karyawan lewat dashboard', function () {
    $this->actingAs(User::factory()->create(['outlet' => 'admin']));

    Livewire::test('attendance.⚡dashboard')
        ->set('name', 'Siti')
        ->set('outlet', 'Gandaria City')
        ->set('shiftStart', '10:00')
        ->set('tolerance', 15)
        ->set('pin', '654321')
        ->call('save');

    $created = Employee::where('name', 'Siti')->firstOrFail();

    expect($created->outlet)->toBe('Gandaria City');
    expect($created->late_tolerance_minutes)->toBe(15);
    expect(Hash::check('654321', $created->pin_hash))->toBeTrue();
});

test('karyawan baru wajib punya PIN', function () {
    $this->actingAs(User::factory()->create(['outlet' => 'admin']));

    Livewire::test('attendance.⚡dashboard')
        ->set('name', 'Tanpa PIN')
        ->set('outlet', 'Blok-M')
        ->call('save')
        ->assertHasErrors('pin');

    expect(Employee::where('name', 'Tanpa PIN')->exists())->toBeFalse();
});

test('statistik menghitung hari hadir dan jam kerja', function () {
    $this->actingAs(User::factory()->create(['outlet' => 'admin']));

    Attendance::factory()->create([
        'employee_id' => $this->employee->id,
        'clock_in_at' => Carbon::now()->startOfDay()->addHours(9),
        'clock_out_at' => Carbon::now()->startOfDay()->addHours(17),
    ]);

    $stats = Livewire::test('attendance.⚡dashboard')->instance()->stats();
    $row = collect($stats)->firstWhere('employee.id', $this->employee->id);

    expect($row['days'])->toBe(1);
    expect($row['hours'])->toBe(8.0);
});
