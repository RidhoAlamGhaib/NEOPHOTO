<?php

use App\Models\Attendance;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function karyawan(array $attributes = []): User
{
    return User::factory()->create(array_merge([
        'role' => User::ROLE_KARYAWAN,
        'outlet' => 'Blok-M',
        'is_active' => true,
    ], $attributes));
}

// ── Halaman absen ───────────────────────────────────────────────────────────

it('redirects guests away from the attendance page', function () {
    $this->get('/absen')->assertRedirect(route('login'));
});

it('keeps non karyawan accounts off the attendance page', function () {
    $this->actingAs(User::factory()->create(['outlet' => 'Blok-M']))
        ->get('/absen')
        ->assertRedirect('/');
});

it('blocks a deactivated karyawan from the attendance page', function () {
    $this->actingAs(karyawan(['is_active' => false]))
        ->get('/absen')
        ->assertForbidden();
});

it('shows the attendance page to a karyawan', function () {
    $this->actingAs(karyawan(['name' => 'Budi']))
        ->get('/absen')
        ->assertOk()
        ->assertSee('Budi')
        ->assertSee('Blok-M')
        ->assertSee('Absen Masuk');
});

it('records a clock in with timestamp and location for the logged in karyawan', function () {
    $user = karyawan(['name' => 'Budi']);

    Livewire::actingAs($user)
        ->test('attendance.⚡absen')
        ->call('setPosition', -6.2443, 106.8003, 12)
        ->call('submit')
        ->assertSee('Absen masuk tercatat');

    $row = Attendance::sole();

    expect($row->user_id)->toBe($user->id)
        ->and($row->outlet)->toBe('Blok-M')
        ->and((float) $row->clock_in_lat)->toBe(-6.2443)
        ->and((float) $row->clock_in_lng)->toBe(106.8003)
        ->and($row->clock_in_accuracy)->toBe(12)
        ->and($row->clock_in_at)->not->toBeNull()
        ->and($row->clock_out_at)->toBeNull();
});

it('records a clock out on the second press of the same day', function () {
    $user = karyawan();

    $component = Livewire::actingAs($user)->test('attendance.⚡absen');

    $component->call('setPosition', -6.2443, 106.8003, 10)->call('submit');
    $component->call('setPosition', -6.2450, 106.8010, 15)
        ->call('submit')
        ->assertSee('Absen pulang tercatat');

    $row = Attendance::sole();

    expect($row->clock_out_at)->not->toBeNull()
        ->and((float) $row->clock_out_lat)->toBe(-6.245)
        ->and(Attendance::count())->toBe(1);
});

it('still records attendance when the browser refuses location', function () {
    Livewire::actingAs(karyawan())
        ->test('attendance.⚡absen')
        ->call('setGeoDenied')
        ->call('submit')
        ->assertSee('Absen masuk tercatat');

    $row = Attendance::sole();

    expect($row->clock_in_lat)->toBeNull()
        ->and($row->clock_in_at)->not->toBeNull();
});

it('counts late minutes against the shift start plus tolerance', function () {
    $user = karyawan(['shift_start' => '09:00', 'late_tolerance_minutes' => 10]);

    $this->travelTo(now()->setTime(9, 25));

    Livewire::actingAs($user)->test('attendance.⚡absen')->call('submit');

    expect(Attendance::sole()->late_minutes)->toBe(15);
});

it('records no lateness while still inside the tolerance', function () {
    $user = karyawan(['shift_start' => '09:00', 'late_tolerance_minutes' => 15]);

    $this->travelTo(now()->setTime(9, 10));

    Livewire::actingAs($user)->test('attendance.⚡absen')->call('submit');

    expect(Attendance::sole()->late_minutes)->toBe(0);
});

it('leaves lateness empty when no shift start is configured', function () {
    Livewire::actingAs(karyawan(['shift_start' => null]))
        ->test('attendance.⚡absen')
        ->call('submit');

    expect(Attendance::sole()->late_minutes)->toBeNull();
});

it('starts a new session instead of closing a session left open for days', function () {
    $user = karyawan();

    Attendance::factory()->create([
        'user_id' => $user->id,
        'outlet' => 'Blok-M',
        'clock_in_at' => now()->subDays(2),
        'clock_out_at' => null,
    ]);

    Livewire::actingAs($user)
        ->test('attendance.⚡absen')
        ->call('submit')
        ->assertSee('Absen masuk tercatat');

    expect(Attendance::count())->toBe(2);
});

it('shows a karyawan only their own attendance history', function () {
    $user = karyawan(['name' => 'Budi']);
    $other = karyawan(['name' => 'Siti']);

    Attendance::factory()->create([
        'user_id' => $user->id,
        'clock_in_at' => now()->subDays(1)->setTime(9, 0),
        'clock_out_at' => now()->subDays(1)->setTime(17, 0),
    ]);
    Attendance::factory()->create([
        'user_id' => $other->id,
        'clock_in_at' => now()->subDays(1)->setTime(10, 0),
        'clock_out_at' => now()->subDays(1)->setTime(18, 0),
    ]);

    $riwayat = Livewire::actingAs($user)->test('attendance.⚡absen')->instance()->riwayat();

    expect($riwayat)->toHaveCount(1)
        ->and($riwayat->first()->user_id)->toBe($user->id);
});

// ── Dashboard admin ─────────────────────────────────────────────────────────

it('keeps the attendance dashboard away from outlet staff', function () {
    $this->actingAs(User::factory()->create(['outlet' => 'Blok-M']))
        ->get('/dashboard/absensi')
        ->assertRedirect('/login');
});

it('sends a karyawan who opens the dashboard back to the attendance page', function () {
    $this->actingAs(karyawan())
        ->get('/dashboard/absensi')
        ->assertRedirect(route('absen'));
});

it('creates a karyawan account from the dashboard', function () {
    Livewire::actingAs(User::factory()->create(['outlet' => 'admin']))
        ->test('attendance.⚡dashboard')
        ->set('name', 'Budi')
        ->set('email', 'budi@neophoto.test')
        ->set('password', 'rahasia123')
        ->set('outlet', 'Gandaria City')
        ->set('shiftStart', '09:00')
        ->set('tolerance', 10)
        ->call('save')
        ->assertHasNoErrors();

    $user = User::where('email', 'budi@neophoto.test')->sole();

    expect($user->role)->toBe(User::ROLE_KARYAWAN)
        ->and($user->outlet)->toBe('Gandaria City')
        ->and($user->late_tolerance_minutes)->toBe(10)
        ->and($user->is_active)->toBeTrue()
        ->and(Hash::check('rahasia123', $user->password))->toBeTrue();
});

it('refuses an outlet that is not open', function () {
    Livewire::actingAs(User::factory()->create(['outlet' => 'admin']))
        ->test('attendance.⚡dashboard')
        ->set('name', 'Budi')
        ->set('email', 'budi@neophoto.test')
        ->set('password', 'rahasia123')
        ->set('outlet', 'Neo Soho')
        ->call('save')
        ->assertHasErrors(['outlet']);
});

it('summarises hours and lateness per karyawan', function () {
    $user = karyawan(['name' => 'Budi']);

    Attendance::factory()->create([
        'user_id' => $user->id,
        'clock_in_at' => now()->startOfMonth()->setTime(9, 15),
        'clock_out_at' => now()->startOfMonth()->setTime(17, 15),
        'late_minutes' => 15,
    ]);

    $stats = Livewire::actingAs(User::factory()->create(['outlet' => 'admin']))
        ->test('attendance.⚡dashboard')
        ->instance()
        ->stats();

    expect($stats)->toHaveCount(1)
        ->and($stats[0]['days'])->toBe(1)
        ->and($stats[0]['hours'])->toBe(8.0)
        ->and($stats[0]['late_minutes'])->toBe(15);
});

it('exports attendance as csv with map links', function () {
    $user = karyawan(['name' => 'Budi']);

    Attendance::factory()->create([
        'user_id' => $user->id,
        'outlet' => 'Blok-M',
        'clock_in_at' => now()->startOfMonth()->setTime(9, 0),
        'clock_out_at' => now()->startOfMonth()->setTime(17, 0),
    ]);

    $response = $this->actingAs(User::factory()->create(['outlet' => 'admin']))
        ->get(route('attendance.export'));

    $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');

    $csv = $response->streamedContent();

    expect($csv)->toContain('Budi')
        ->toContain('Blok-M')
        ->toContain('https://www.google.com/maps?q=');
});

// ── Tabel outlets ───────────────────────────────────────────────────────────

it('seeds only the two open outlets as active', function () {
    expect(Outlet::activeNames())->toBe(['Blok-M', 'Gandaria City'])
        ->and(Outlet::allNames())->toContain('Neo Soho', 'Kota Kasablanka');
});

it('treats blok m and blok-m as the same outlet', function () {
    expect(Outlet::canonical('Blok M'))->toBe('Blok-M')
        ->and(Outlet::canonical('blok-m'))->toBe('Blok-M')
        ->and(Outlet::sameOutlet('Blok M', 'Blok-M'))->toBeTrue()
        ->and(Outlet::canonical('Outlet Antah Berantah'))->toBeNull();
});

// ── Batas akses kasir vs karyawan ───────────────────────────────────────────

it('keeps karyawan accounts out of the kasir pages', function (string $path) {
    $this->actingAs(karyawan())
        ->get($path)
        ->assertRedirect(route('absen'));
})->with([
    '/store',
    '/checkout/1',
    '/dashboard/machines',
]);

it('still lets a kasir account open the kasir pages', function () {
    $this->actingAs(User::factory()->create(['outlet' => 'Blok-M', 'role' => null]))
        ->get('/dashboard/machines')
        ->assertOk();
});
