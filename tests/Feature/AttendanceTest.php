<?php

use App\Models\Attendance;
use App\Models\Outlet;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
});

/** Data URL JPEG kecil, menirukan hasil kompresi kamera di HP. */
function selfieDataUrl(int $width = 120, int $height = 160): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, imagecolorallocate($image, 180, 140, 200));

    ob_start();
    imagejpeg($image, null, 85);
    $binary = (string) ob_get_clean();
    imagedestroy($image);

    return 'data:image/jpeg;base64,'.base64_encode($binary);
}

function karyawan(array $attributes = []): User
{
    return User::factory()->create(array_merge([
        'role' => User::ROLE_KARYAWAN,
        'outlet' => 'Blok-M',
        'is_active' => true,
    ], $attributes));
}

/** Shift bawaan dari migration, dicari lewat namanya. */
function shift(string $nama): Shift
{
    return Shift::where('nama', $nama)->sole();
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
        ->assertSee('Ambil Foto Selfie')
        ->assertSee('Ambil foto dulu');
});

it('records a clock in with timestamp and location for the logged in karyawan', function () {
    $user = karyawan(['name' => 'Budi']);

    Livewire::actingAs($user)
        ->test('attendance.⚡absen')
        ->call('setPosition', -6.2443, 106.8003, 12)
        ->call('setPhoto', selfieDataUrl())->call('submit')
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

    $component->call('setPosition', -6.2443, 106.8003, 10)->call('setPhoto', selfieDataUrl())->call('submit');
    $component->call('setPosition', -6.2450, 106.8010, 15)
        ->call('setPhoto', selfieDataUrl())->call('submit')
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
        ->call('setPhoto', selfieDataUrl())->call('submit')
        ->assertSee('Absen masuk tercatat');

    $row = Attendance::sole();

    expect($row->clock_in_lat)->toBeNull()
        ->and($row->clock_in_at)->not->toBeNull();
});

it('counts late minutes against the shift start plus tolerance', function () {
    $pagi = shift('Pagi');
    $pagi->update(['jam_masuk' => '09:00', 'toleransi_menit' => 10]);
    $user = karyawan(['shift_id' => $pagi->id]);

    $this->travelTo(now()->setTime(9, 25));

    Livewire::actingAs($user)->test('attendance.⚡absen')->call('setPhoto', selfieDataUrl())->call('submit');

    expect(Attendance::sole()->late_minutes)->toBe(15);
});

it('records no lateness while still inside the tolerance', function () {
    $pagi = shift('Pagi');
    $pagi->update(['jam_masuk' => '09:00', 'toleransi_menit' => 15]);
    $user = karyawan(['shift_id' => $pagi->id]);

    $this->travelTo(now()->setTime(9, 10));

    Livewire::actingAs($user)->test('attendance.⚡absen')->call('setPhoto', selfieDataUrl())->call('submit');

    expect(Attendance::sole()->late_minutes)->toBe(0);
});

it('leaves lateness empty when no shift is assigned', function () {
    Livewire::actingAs(karyawan(['shift_id' => null]))
        ->test('attendance.⚡absen')
        ->call('setPhoto', selfieDataUrl())->call('submit');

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
        ->call('setPhoto', selfieDataUrl())->call('submit')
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
        ->set('shiftId', shift('Siang')->id)
        ->call('save')
        ->assertHasNoErrors();

    $user = User::where('email', 'budi@neophoto.test')->sole();

    expect($user->role)->toBe(User::ROLE_KARYAWAN)
        ->and($user->outlet)->toBe('Gandaria City')
        ->and($user->shift->nama)->toBe('Siang')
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
        ->and($stats[0]['minutes'])->toBe(480)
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

// ── Foto selfie ─────────────────────────────────────────────────────────────

it('refuses to record attendance without a photo', function () {
    Livewire::actingAs(karyawan())
        ->test('attendance.⚡absen')
        ->call('submit')
        ->assertSee('Ambil foto dulu sebelum absen');

    expect(Attendance::count())->toBe(0);
});

it('stores the selfie on the private disk and keeps the path', function () {
    $user = karyawan();

    Livewire::actingAs($user)
        ->test('attendance.⚡absen')
        ->call('setPhoto', selfieDataUrl())
        ->call('submit')
        ->assertSee('Absen masuk tercatat');

    $row = Attendance::sole();

    expect($row->clock_in_photo_path)->toStartWith('absen/')
        ->and($row->clock_in_photo_path)->toEndWith('.jpg')
        ->and($row->hasPhoto('in'))->toBeTrue()
        ->and($row->hasPhoto('out'))->toBeFalse();

    Storage::disk('local')->assertExists($row->clock_in_photo_path);
});

it('stores a second selfie when clocking out', function () {
    $user = karyawan();

    $component = Livewire::actingAs($user)->test('attendance.⚡absen');

    $component->call('setPhoto', selfieDataUrl())->call('submit');
    $component->call('setPhoto', selfieDataUrl())->call('submit');

    $row = Attendance::sole();

    expect($row->hasPhoto('out'))->toBeTrue()
        ->and($row->clock_out_photo_path)->not->toBe($row->clock_in_photo_path);
});

it('clears the held photo after a successful absen so the next one needs a fresh shot', function () {
    $component = Livewire::actingAs(karyawan())
        ->test('attendance.⚡absen')
        ->call('setPhoto', selfieDataUrl())
        ->call('submit');

    $component->assertSet('photo', '');
});

it('rejects anything that is not a jpeg from the camera', function (string $payload) {
    Livewire::actingAs(karyawan())
        ->test('attendance.⚡absen')
        ->call('setPhoto', $payload)
        ->call('submit')
        ->assertSee('Foto harus berupa JPEG dari kamera');

    expect(Attendance::count())->toBe(0);
})->with([
    'png disguised' => 'data:image/jpeg;base64,'.
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
    'wrong mime' => 'data:image/png;base64,iVBORw0KGgo=',
    'plain text' => 'bukan-foto',
]);

it('shows a photo to the karyawan who took it', function () {
    $user = karyawan();

    Livewire::actingAs($user)
        ->test('attendance.⚡absen')
        ->call('setPhoto', selfieDataUrl())
        ->call('submit');

    $row = Attendance::sole();

    $this->actingAs($user)
        ->get(route('attendance.photo', [$row, 'in']))
        ->assertOk()
        ->assertHeader('content-type', 'image/jpeg');
});

it('hides a photo from a different karyawan', function () {
    $owner = karyawan();
    $other = karyawan();

    Livewire::actingAs($owner)
        ->test('attendance.⚡absen')
        ->call('setPhoto', selfieDataUrl())
        ->call('submit');

    $this->actingAs($other)
        ->get(route('attendance.photo', [Attendance::sole(), 'in']))
        ->assertForbidden();
});

it('shows any photo to an admin', function () {
    Livewire::actingAs(karyawan())
        ->test('attendance.⚡absen')
        ->call('setPhoto', selfieDataUrl())
        ->call('submit');

    $this->actingAs(User::factory()->create(['outlet' => 'admin']))
        ->get(route('attendance.photo', [Attendance::sole(), 'in']))
        ->assertOk();
});

it('returns not found for a session with no photo on that side', function () {
    $user = karyawan();

    Livewire::actingAs($user)
        ->test('attendance.⚡absen')
        ->call('setPhoto', selfieDataUrl())
        ->call('submit');

    $this->actingAs($user)
        ->get(route('attendance.photo', [Attendance::sole(), 'out']))
        ->assertNotFound();
});

it('puts photo links in the csv export', function () {
    Livewire::actingAs(karyawan(['name' => 'Budi']))
        ->test('attendance.⚡absen')
        ->call('setPhoto', selfieDataUrl())
        ->call('submit');

    $response = $this->actingAs(User::factory()->create(['outlet' => 'admin']))
        ->get(route('attendance.export'));

    $csv = $response->streamedContent();

    expect($csv)->toContain('Foto Masuk')
        ->toContain(route('attendance.photo', [Attendance::sole(), 'in']));
});

// ── Shift pagi dan siang ────────────────────────────────────────────────────

it('ships two shifts, pagi and siang, ordered by start time', function () {
    expect(Shift::aktif()->pluck('nama')->all())->toBe(['Pagi', 'Siang']);
});

it('counts lateness against the siang shift for a siang karyawan', function () {
    $siang = shift('Siang');
    $siang->update(['jam_masuk' => '15:00', 'toleransi_menit' => 10]);

    $user = karyawan(['shift_id' => $siang->id]);

    $this->travelTo(now()->setTime(15, 30));

    Livewire::actingAs($user)
        ->test('attendance.⚡absen')
        ->call('setPhoto', selfieDataUrl())
        ->call('submit');

    expect(Attendance::sole()->late_minutes)->toBe(20);
});

it('does not call a siang karyawan late for arriving at the pagi hour', function () {
    $user = karyawan(['shift_id' => shift('Siang')->id]);

    $this->travelTo(now()->setTime(9, 0));

    Livewire::actingAs($user)
        ->test('attendance.⚡absen')
        ->call('setPhoto', selfieDataUrl())
        ->call('submit');

    expect(Attendance::sole()->late_minutes)->toBe(0);
});

it('changes the shift hour for everyone on that shift at once', function () {
    $pagi = shift('Pagi');
    karyawan(['shift_id' => $pagi->id]);
    karyawan(['shift_id' => $pagi->id]);

    Livewire::actingAs(User::factory()->create(['outlet' => 'admin']))
        ->test('attendance.⚡dashboard')
        ->set("shiftForm.{$pagi->id}.jam", '08:30')
        ->set("shiftForm.{$pagi->id}.toleransi", 5)
        ->call('saveShifts')
        ->assertHasNoErrors();

    $pagi->refresh();

    expect($pagi->jamMasukSingkat())->toBe('08:30')
        ->and($pagi->toleransi_menit)->toBe(5)
        ->and(User::where('shift_id', $pagi->id)->count())->toBe(2);
});

it('refuses a shift hour that is not a real time', function () {
    $pagi = shift('Pagi');

    Livewire::actingAs(User::factory()->create(['outlet' => 'admin']))
        ->test('attendance.⚡dashboard')
        ->set("shiftForm.{$pagi->id}.jam", 'pagi-pagi')
        ->call('saveShifts')
        ->assertHasErrors(["shiftForm.{$pagi->id}.jam"]);

    expect($pagi->refresh()->jamMasukSingkat())->toBe('09:00');
});

it('requires a shift when creating a karyawan account', function () {
    Livewire::actingAs(User::factory()->create(['outlet' => 'admin']))
        ->test('attendance.⚡dashboard')
        ->set('name', 'Budi')
        ->set('email', 'budi@neophoto.test')
        ->set('password', 'rahasia123')
        ->set('outlet', 'Blok-M')
        ->set('shiftId', null)
        ->call('save')
        ->assertHasErrors(['shiftId']);
});

it('shows the karyawan their shift on the absen page', function () {
    $this->actingAs(karyawan(['shift_id' => shift('Siang')->id]))
        ->get('/absen')
        ->assertOk()
        ->assertSee('Shift Siang (15:00)');
});

it('puts the shift in the csv export', function () {
    $user = karyawan(['name' => 'Budi', 'shift_id' => shift('Pagi')->id]);

    Attendance::factory()->create([
        'user_id' => $user->id,
        'clock_in_at' => now()->startOfMonth()->setTime(9, 0),
        'clock_out_at' => now()->startOfMonth()->setTime(17, 0),
    ]);

    $csv = $this->actingAs(User::factory()->create(['outlet' => 'admin']))
        ->get(route('attendance.export'))
        ->streamedContent();

    expect($csv)->toContain('Shift')
        ->toContain('Pagi (09:00)');
});
