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

/**
 * Komponen absen untuk karyawan ini, dengan shift sudah dipilih. Absen masuk
 * selalu butuh pilihan shift, jadi hampir semua tes memerlukannya.
 */
function absen(User $user, ?string $namaShift = 'Pagi')
{
    $component = Livewire::actingAs($user)->test('attendance.⚡absen');

    if ($namaShift !== null) {
        $component->call('pilihShift', shift($namaShift)->id);
    }

    return $component;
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
        ->assertSee('Absen 1. Clock In')
        ->assertSee('Ambil Foto')
        ->assertSee('Pilih shift dulu');
});

it('records a clock in with timestamp and location for the logged in karyawan', function () {
    $user = karyawan(['name' => 'Budi']);

    absen($user)
        ->call('setPosition', -6.2443, 106.8003, 12)
        ->call('setPhoto', selfieDataUrl())->call('submit')
        ->assertSee('Absen 1. Clock In shift Pagi tercatat');

    $row = Attendance::sole();

    expect($row->user_id)->toBe($user->id)
        ->and($row->outlet)->toBe('Blok-M')
        ->and((float) $row->clock_in_lat)->toBe(-6.2443)
        ->and((float) $row->clock_in_lng)->toBe(106.8003)
        ->and($row->clock_in_accuracy)->toBe(12)
        ->and($row->clock_in_at)->not->toBeNull()
        ->and($row->clock_out_at)->toBeNull();
});

it('records the full attendance progression with four selfies', function () {
    $user = karyawan();

    $component = absen($user);

    $component->call('setPosition', -6.2443, 106.8003, 10)->call('setPhoto', selfieDataUrl())->call('submit');
    $component->call('setPhoto', selfieDataUrl())->call('submit')
        ->assertSee('Absen 2. Break Time Out tercatat');
    $component->assertSee('Absen 3. Break Time In');
    $component->call('setPhoto', selfieDataUrl())->call('submit')
        ->assertSee('Absen 3. Break Time In tercatat');
    $component->assertSee('Absen 4. Clock Out');
    $component->call('setPosition', -6.2450, 106.8010, 15)
        ->call('setPhoto', selfieDataUrl())->call('submit')
        ->assertSee('Absen 4. Clock Out tercatat');

    $row = Attendance::sole();

    expect($row->clock_out_at)->not->toBeNull()
        ->and((float) $row->clock_out_lat)->toBe(-6.245)
        ->and($row->break_out_at)->not->toBeNull()
        ->and($row->break_out_photo_path)->toStartWith('absen/')
        ->and($row->break_in_at)->not->toBeNull()
        ->and($row->break_in_photo_path)->toStartWith('absen/')
        ->and(Attendance::count())->toBe(1);

    $photoPaths = [
        $row->clock_in_photo_path,
        $row->break_out_photo_path,
        $row->break_in_photo_path,
        $row->clock_out_photo_path,
    ];

    expect($row->clock_in_photo_path)->toStartWith("absen/{$user->id}/shift-")
        ->and(collect($photoPaths)->map(fn (string $path): string => dirname($path))->unique())->toHaveCount(1);
});

it('still records attendance when the browser refuses location', function () {
    absen(karyawan())
        ->call('setGeoDenied')
        ->call('setPhoto', selfieDataUrl())->call('submit')
        ->assertSee('Absen 1. Clock In shift Pagi tercatat');

    $row = Attendance::sole();

    expect($row->clock_in_lat)->toBeNull()
        ->and($row->clock_in_at)->not->toBeNull();
});

it('counts late minutes against the chosen shift plus tolerance', function () {
    shift('Pagi')->update(['jam_masuk' => '09:00', 'toleransi_menit' => 10]);

    $this->travelTo(now()->setTime(9, 25));

    absen(karyawan(), 'Pagi')->call('setPhoto', selfieDataUrl())->call('submit');

    expect(Attendance::sole()->late_minutes)->toBe(15);
});

it('records no lateness while still inside the tolerance', function () {
    shift('Pagi')->update(['jam_masuk' => '09:00', 'toleransi_menit' => 15]);

    $this->travelTo(now()->setTime(9, 10));

    absen(karyawan(), 'Pagi')->call('setPhoto', selfieDataUrl())->call('submit');

    expect(Attendance::sole()->late_minutes)->toBe(0);
});

it('refuses a clock in until a shift is picked', function () {
    absen(karyawan(), null)
        ->call('setPhoto', selfieDataUrl())
        ->call('submit')
        ->assertSee('Pilih shift dulu');

    expect(Attendance::count())->toBe(0);
});

it('stores the shift the karyawan picked on the attendance row', function () {
    absen(karyawan(), 'Siang')->call('setPhoto', selfieDataUrl())->call('submit');

    expect(Attendance::sole()->shift->nama)->toBe('Siang');
});

it('lets the same karyawan work pagi one day and siang the next', function () {
    $user = karyawan();

    $this->travelTo(now()->startOfMonth()->setTime(9, 0));
    absen($user, 'Pagi')->call('setPhoto', selfieDataUrl())->call('submit');

    $this->travelTo(now()->addDay()->setTime(15, 0));
    absen($user, 'Siang')->call('setPhoto', selfieDataUrl())->call('submit');

    expect(Attendance::with('shift')->get()->pluck('shift.nama')->all())
        ->toBe(['Pagi', 'Siang']);
});

it('starts a new session instead of closing a session left open for days', function () {
    $user = karyawan();

    Attendance::factory()->create([
        'user_id' => $user->id,
        'outlet' => 'Blok-M',
        'clock_in_at' => now()->subDays(2),
        'clock_out_at' => null,
    ]);

    absen($user)
        ->call('setPhoto', selfieDataUrl())->call('submit')
        ->assertSee('Absen 1. Clock In shift Pagi tercatat');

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

    $riwayat = absen($user)->instance()->riwayat();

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
        ->set('phone', '081234567890')
        ->set('password', 'rahasia123')
        ->set('outlet', 'Gandaria City')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('No. Telepon')
        ->assertSee('081234567890');

    $user = User::where('email', 'budi@neophoto.test')->sole();

    expect($user->role)->toBe(User::ROLE_KARYAWAN)
        ->and($user->outlet)->toBe('Gandaria City')
        ->and($user->phone)->toBe('081234567890')
        ->and($user->is_active)->toBeTrue()
        ->and(Hash::check('rahasia123', $user->password))->toBeTrue();
});

it('edits a karyawan below the table using a separate form and closes it after saving', function () {
    $user = karyawan([
        'name' => 'Budi',
        'email' => 'budi@neophoto.test',
        'phone' => '081234567890',
    ]);
    $component = Livewire::actingAs(User::factory()->create(['outlet' => 'admin']))
        ->test('attendance.⚡dashboard')
        ->assertSee('x-show="open"', false)
        ->assertSee('x-cloak', false)
        ->assertSee('x-on:click="$dispatch(\'employee-edit-open\')"', false)
        ->assertSee('x-on:click="$dispatch(\'employee-edit-closed\')"', false)
        ->set('name', 'Draft karyawan baru')
        ->call('edit', $user->id)
        ->assertSet('name', 'Draft karyawan baru')
        ->assertSet('editName', 'Budi')
        ->assertSet('editPhone', '081234567890')
        ->assertSee('Ubah akun karyawan')
        ->assertSee('Tambah akun karyawan');

    $html = $component->html();
    $tablePosition = strpos($html, 'Rekap per karyawan');
    $editFormPosition = strpos($html, 'Ubah akun karyawan');
    $shiftSettingsPosition = strpos($html, 'Jam shift');

    expect($tablePosition)->toBeInt()
        ->and($editFormPosition)->toBeInt()
        ->and($shiftSettingsPosition)->toBeInt()
        ->and($editFormPosition)->toBeGreaterThan($tablePosition)
        ->and($editFormPosition)->toBeLessThan($shiftSettingsPosition);

    $component->set('editName', 'Budi Baru')
        ->set('editEmail', 'budi.baru@neophoto.test')
        ->set('editPhone', '081399988877')
        ->call('saveEdit')
        ->assertHasNoErrors()
        ->assertSet('editingId', null)
        ->assertSet('name', 'Draft karyawan baru')
        ->assertDispatched('employee-edit-closed')
        ->assertSee('Budi Baru');

    expect($user->fresh()->name)->toBe('Budi Baru')
        ->and($user->fresh()->email)->toBe('budi.baru@neophoto.test')
        ->and($user->fresh()->phone)->toBe('081399988877');
});

it('hides the employee edit form when editing is canceled', function () {
    $user = karyawan(['name' => 'Budi']);
    $component = Livewire::actingAs(User::factory()->create(['outlet' => 'admin']))
        ->test('attendance.⚡dashboard')
        ->call('edit', $user->id)
        ->assertSee('Ubah akun karyawan')
        ->call('cancelEdit')
        ->assertSet('editingId', null)
        ->assertDispatched('employee-edit-closed');

    expect($user->fresh()->name)->toBe('Budi');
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
    absen(karyawan())
        ->call('submit')
        ->assertSee('Ambil foto dulu sebelum absen');

    expect(Attendance::count())->toBe(0);
});

it('stores the selfie on the private disk and keeps the path', function () {
    $user = karyawan();

    absen($user)
        ->call('setPhoto', selfieDataUrl())
        ->call('submit')
        ->assertSee('Absen 1. Clock In shift Pagi tercatat');

    $row = Attendance::sole();

    expect($row->clock_in_photo_path)->toStartWith('absen/')
        ->and($row->clock_in_photo_path)->toEndWith('.jpg')
        ->and($row->hasPhoto('in'))->toBeTrue()
        ->and($row->hasPhoto('out'))->toBeFalse();

    Storage::disk('local')->assertExists($row->clock_in_photo_path);
});

it('stores a second selfie when clocking out', function () {
    $user = karyawan();

    $component = absen($user);

    $component->call('setPhoto', selfieDataUrl())->call('submit');
    $component->call('setPhoto', selfieDataUrl())->call('submit');
    $component->call('setPhoto', selfieDataUrl())->call('submit');
    $component->call('setPhoto', selfieDataUrl())->call('submit');

    $row = Attendance::sole();

    expect($row->hasPhoto('out'))->toBeTrue()
        ->and($row->clock_out_photo_path)->not->toBe($row->clock_in_photo_path);
});

it('lets karyawan replace all four photos without changing attendance details', function () {
    $user = karyawan();
    $component = absen($user);

    foreach ([
        [-6.2443, 106.8003],
        [-6.2444, 106.8004],
        [-6.2445, 106.8005],
        [-6.2446, 106.8006],
    ] as [$lat, $lng]) {
        $component->call('setPosition', $lat, $lng, 10)
            ->call('setPhoto', selfieDataUrl())
            ->call('submit');
    }

    $row = Attendance::sole();
    $steps = [
        'in' => 'Absen 1. Clock In',
        'break_out' => 'Absen 2. Break Time Out',
        'break_in' => 'Absen 3. Break Time In',
        'out' => 'Absen 4. Clock Out',
    ];
    $originalTimes = [
        'clock_in_at' => $row->clock_in_at->format('Y-m-d H:i:s'),
        'break_out_at' => $row->break_out_at->format('Y-m-d H:i:s'),
        'break_in_at' => $row->break_in_at->format('Y-m-d H:i:s'),
        'clock_out_at' => $row->clock_out_at->format('Y-m-d H:i:s'),
    ];
    $originalLocations = $row->only([
        'clock_in_lat', 'clock_in_lng', 'break_out_lat', 'break_out_lng',
        'break_in_lat', 'break_in_lng', 'clock_out_lat', 'clock_out_lng',
    ]);

    foreach ($steps as $which => $label) {
        $oldPath = $row->photoPath($which);
        $oldUrl = $row->photoUrl($which);
        Storage::disk('local')->assertExists($oldPath);

        $component->call('startPhotoRetake', $row->id, $which)
            ->assertSee('Mengganti foto:')
            ->call('setPhoto', selfieDataUrl())
            ->call('submit')
            ->assertSee("Foto {$label} berhasil diperbarui.");

        $row->refresh();
        $newPath = $row->photoPath($which);

        expect($newPath)->not->toBe($oldPath);
        expect($row->photoUrl($which))->not->toBe($oldUrl);
        expect(dirname($newPath))->toBe(dirname($oldPath));
        Storage::disk('local')->assertExists($newPath);
        Storage::disk('local')->assertMissing($oldPath);
    }

    expect($row->clock_in_at->format('Y-m-d H:i:s'))->toBe($originalTimes['clock_in_at'])
        ->and($row->break_out_at->format('Y-m-d H:i:s'))->toBe($originalTimes['break_out_at'])
        ->and($row->break_in_at->format('Y-m-d H:i:s'))->toBe($originalTimes['break_in_at'])
        ->and($row->clock_out_at->format('Y-m-d H:i:s'))->toBe($originalTimes['clock_out_at'])
        ->and($row->only([
            'clock_in_lat', 'clock_in_lng', 'break_out_lat', 'break_out_lng',
            'break_in_lat', 'break_in_lng', 'clock_out_lat', 'clock_out_lng',
        ]))->toBe($originalLocations)
        ->and(Attendance::count())->toBe(1);

    $component->assertSee('Ganti foto Absen 1. Clock In')
        ->assertSee('Ganti foto Absen 2. Break Time Out')
        ->assertSee('Ganti foto Absen 3. Break Time In')
        ->assertSee('Ganti foto Absen 4. Clock Out');
});

it('limits photo retakes to the most recent shift when no shift is open', function () {
    $user = karyawan();
    $now = now();
    $older = Attendance::factory()->create([
        'user_id' => $user->id,
        'clock_in_at' => $now->copy()->subDays(2),
        'clock_out_at' => $now->copy()->subDays(2)->addHours(8),
        'clock_in_photo_path' => 'absen/older-in.jpg',
    ]);
    $latest = Attendance::factory()->create([
        'user_id' => $user->id,
        'clock_in_at' => $now->copy()->subDay(),
        'clock_out_at' => $now->copy()->subDay()->addHours(8),
        'clock_in_photo_path' => 'absen/latest-in.jpg',
    ]);
    $component = absen($user);
    $olderButton = "wire:click=\"startPhotoRetake({$older->id}, 'in')\"";
    $latestButton = "wire:click=\"startPhotoRetake({$latest->id}, 'in')\"";

    $component->assertSee($latestButton, false)
        ->assertDontSee($olderButton, false)
        ->call('startPhotoRetake', $older->id, 'in')
        ->assertSee('Foto absen tidak dapat diubah.')
        ->call('startPhotoRetake', $latest->id, 'in')
        ->call('setPhoto', selfieDataUrl())
        ->call('submit')
        ->assertSee('Foto Absen 1. Clock In berhasil diperbarui.');

    expect($older->fresh()->clock_in_photo_path)->toBe('absen/older-in.jpg')
        ->and($latest->fresh()->clock_in_photo_path)->not->toBe('absen/latest-in.jpg');
});

it('shows only the open shift photo retakes below the main attendance button', function () {
    $user = karyawan();
    $now = now();
    $older = Attendance::factory()->create([
        'user_id' => $user->id,
        'clock_in_at' => $now->copy()->subDay(),
        'clock_out_at' => $now->copy()->subDay()->addHours(8),
        'clock_in_photo_path' => 'absen/older-in.jpg',
    ]);
    $open = Attendance::factory()->create([
        'user_id' => $user->id,
        'clock_in_at' => $now->copy()->subHours(2),
        'clock_out_at' => null,
        'clock_in_photo_path' => 'absen/open-in.jpg',
    ]);
    $originalClockInAt = $open->clock_in_at->format('Y-m-d H:i:s');
    $component = absen($user);
    $html = $component->html();
    $submitPosition = strpos($html, 'wire:click="submit"');
    $openRetakeButton = "wire:click=\"startPhotoRetake({$open->id}, 'in')\"";
    $openRetakePosition = strpos($html, $openRetakeButton);

    expect($submitPosition)->toBeInt()
        ->and($openRetakePosition)->toBeInt()
        ->and($openRetakePosition)->toBeGreaterThan($submitPosition)
        ->and($html)->not->toContain("startPhotoRetake({$older->id}, 'in')");

    $component->call('startPhotoRetake', $older->id, 'in')
        ->assertSee('Foto absen tidak dapat diubah.')
        ->call('startPhotoRetake', $open->id, 'in')
        ->call('setPhoto', selfieDataUrl())
        ->call('submit')
        ->assertSee('Foto Absen 1. Clock In berhasil diperbarui.');

    expect($open->fresh()->clock_out_at)->toBeNull()
        ->and($open->fresh()->clock_in_at->format('Y-m-d H:i:s'))->toBe($originalClockInAt);
});

it('prevents a karyawan from replacing another karyawan photo', function () {
    $owner = karyawan();
    $other = karyawan();
    $oldPath = 'absen/2026/12/clock-in.jpg';
    Storage::disk('local')->put($oldPath, 'original');
    $row = Attendance::factory()->create([
        'user_id' => $owner->id,
        'clock_in_photo_path' => $oldPath,
    ]);

    $component = absen($other);

    $component->call('startPhotoRetake', $row->id, 'in')
        ->assertSee('Foto absen tidak dapat diubah.');

    $component->set('retakeAttendanceId', $row->id)
        ->set('retakeWhich', 'in')
        ->call('setPhoto', selfieDataUrl())
        ->call('submit')
        ->assertSee('Foto absen tidak dapat diubah.');

    expect(Attendance::count())->toBe(1)
        ->and($row->fresh()->clock_in_photo_path)->toBe($oldPath);
    Storage::disk('local')->assertExists($oldPath);
});

it('keeps the original attendance photo when a retake is invalid', function () {
    $user = karyawan();
    $oldPath = 'absen/2026/12/clock-in.jpg';
    Storage::disk('local')->put($oldPath, 'original');
    $row = Attendance::factory()->create([
        'user_id' => $user->id,
        'clock_in_photo_path' => $oldPath,
    ]);

    absen($user)
        ->call('startPhotoRetake', $row->id, 'in')
        ->call('setPhoto', 'bukan-foto')
        ->call('submit')
        ->assertSee('Foto harus berupa JPEG dari kamera');

    expect($row->fresh()->clock_in_photo_path)->toBe($oldPath);
    Storage::disk('local')->assertExists($oldPath);
});

it('clears the held photo after a successful absen so the next one needs a fresh shot', function () {
    $component = absen(karyawan())
        ->call('setPhoto', selfieDataUrl())
        ->call('submit');

    $component->assertSet('photo', '');
});

it('rejects anything that is not a jpeg from the camera', function (string $payload) {
    absen(karyawan())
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

    absen($user)
        ->call('setPhoto', selfieDataUrl())
        ->call('submit');

    $row = Attendance::sole();

    $this->actingAs($user)
        ->get(route('attendance.photo', [$row, 'in']))
        ->assertOk()
        ->assertHeader('content-type', 'image/jpeg')
        ->assertHeader('cache-control', 'no-store, private');
});

it('hides a photo from a different karyawan', function () {
    $owner = karyawan();
    $other = karyawan();

    absen($owner)
        ->call('setPhoto', selfieDataUrl())
        ->call('submit');

    $this->actingAs($other)
        ->get(route('attendance.photo', [Attendance::sole(), 'in']))
        ->assertForbidden();
});

it('shows any photo to an admin', function () {
    absen(karyawan())
        ->call('setPhoto', selfieDataUrl())
        ->call('submit');

    $this->actingAs(User::factory()->create(['outlet' => 'admin']))
        ->get(route('attendance.photo', [Attendance::sole(), 'in']))
        ->assertOk();
});

it('returns not found for a session with no photo on that side', function () {
    $user = karyawan();

    absen($user)
        ->call('setPhoto', selfieDataUrl())
        ->call('submit');

    $this->actingAs($user)
        ->get(route('attendance.photo', [Attendance::sole(), 'out']))
        ->assertNotFound();
});

it('puts photo links in the csv export', function () {
    absen(karyawan(['name' => 'Budi']))
        ->call('setPhoto', selfieDataUrl())
        ->call('submit');

    $response = $this->actingAs(User::factory()->create(['outlet' => 'admin']))
        ->get(route('attendance.export'));

    $csv = $response->streamedContent();

    expect($csv)->toContain('Foto Masuk')
        ->toContain(Attendance::sole()->photoUrl('in'));
});

// ── Catatan pulang ──────────────────────────────────────────────────────────

it('offers a note box only when clocking out', function () {
    $user = karyawan();

    $this->actingAs($user)->get('/absen')->assertOk()->assertDontSee('absen-catatan');

    absen($user)->call('setPhoto', selfieDataUrl())->call('submit');

    $this->actingAs($user)->get('/absen')->assertOk()->assertSee('absen-catatan');
});

it('saves the note the karyawan writes when clocking out', function () {
    $user = karyawan();

    $component = absen($user);
    $component->call('setPhoto', selfieDataUrl())->call('submit');
    $component->call('setPhoto', selfieDataUrl())->call('submit');
    $component->call('setPhoto', selfieDataUrl())->call('submit');
    $component->set('catatan', '  AC rusak dari siang  ')
        ->call('setPhoto', selfieDataUrl())
        ->call('submit')
        ->assertSee('Absen 4. Clock Out tercatat');

    expect(Attendance::sole()->clock_out_note)->toBe('AC rusak dari siang');
});

it('leaves the note empty when the karyawan writes nothing', function () {
    $user = karyawan();

    $component = absen($user);
    $component->call('setPhoto', selfieDataUrl())->call('submit');
    $component->call('setPhoto', selfieDataUrl())->call('submit');
    $component->call('setPhoto', selfieDataUrl())->call('submit');
    $component->set('catatan', '   ')->call('setPhoto', selfieDataUrl())->call('submit');

    expect(Attendance::sole()->clock_out_note)->toBeNull();
});

it('refuses a note longer than five hundred characters', function () {
    $user = karyawan();

    $component = absen($user);
    $component->call('setPhoto', selfieDataUrl())->call('submit');
    $component->call('setPhoto', selfieDataUrl())->call('submit');
    $component->call('setPhoto', selfieDataUrl())->call('submit');
    $component->set('catatan', str_repeat('a', 501))
        ->call('setPhoto', selfieDataUrl())
        ->call('submit')
        ->assertSee('Catatan kepanjangan');

    expect(Attendance::sole()->clock_out_at)->toBeNull();
});

it('shows the note to the karyawan in their own history', function () {
    $user = karyawan();

    Attendance::factory()->create([
        'user_id' => $user->id,
        'clock_in_at' => now()->subHours(9),
        'clock_out_at' => now()->subHour(),
        'clock_out_note' => 'Titip kunci ke Budi',
    ]);

    $this->actingAs($user)->get('/absen')->assertOk()->assertSee('Titip kunci ke Budi');
});

it('shows the note to the admin on the dashboard', function () {
    Attendance::factory()->create([
        'user_id' => karyawan()->id,
        'clock_in_at' => now()->subHours(9),
        'clock_out_at' => now()->subHour(),
        'clock_out_note' => 'Lembur bantu event',
    ]);

    $this->actingAs(User::factory()->create(['outlet' => 'admin']))
        ->get('/dashboard/absensi')
        ->assertOk()
        ->assertSee('Lembur bantu event');
});

it('puts the note in the csv export', function () {
    Attendance::factory()->create([
        'user_id' => karyawan()->id,
        'clock_in_at' => now()->startOfMonth()->setTime(9, 0),
        'clock_out_at' => now()->startOfMonth()->setTime(17, 0),
        'clock_out_note' => 'Printer macet',
    ]);

    $csv = $this->actingAs(User::factory()->create(['outlet' => 'admin']))
        ->get(route('attendance.export'))
        ->streamedContent();

    expect($csv)->toContain('Catatan Pulang')->toContain('Printer macet');
});

// ── Shift pagi dan siang ────────────────────────────────────────────────────

it('ships two shifts, pagi and siang, ordered by start time', function () {
    expect(Shift::aktif()->pluck('nama')->all())->toBe(['Pagi', 'Siang']);
});

it('counts lateness against the siang hour when siang is picked', function () {
    shift('Siang')->update(['jam_masuk' => '15:00', 'toleransi_menit' => 10]);

    $this->travelTo(now()->setTime(15, 30));

    absen(karyawan(), 'Siang')
        ->call('setPhoto', selfieDataUrl())
        ->call('submit');

    expect(Attendance::sole()->late_minutes)->toBe(20);
});

it('does not call someone late for arriving early for the siang shift', function () {
    $this->travelTo(now()->setTime(9, 0));

    absen(karyawan(), 'Siang')
        ->call('setPhoto', selfieDataUrl())
        ->call('submit');

    expect(Attendance::sole()->late_minutes)->toBe(0);
});

it('changes the shift hour for everyone on that shift at once', function () {
    $pagi = shift('Pagi');

    Livewire::actingAs(User::factory()->create(['outlet' => 'admin']))
        ->test('attendance.⚡dashboard')
        ->set("shiftForm.{$pagi->id}.jam", '08:30')
        ->set("shiftForm.{$pagi->id}.toleransi", 5)
        ->call('saveShifts')
        ->assertHasNoErrors();

    $pagi->refresh();

    expect($pagi->jamMasukSingkat())->toBe('08:30')
        ->and($pagi->toleransi_menit)->toBe(5);
});

it('leaves lateness already recorded alone when the shift hour moves', function () {
    $this->travelTo(now()->setTime(9, 30));

    absen(karyawan(), 'Pagi')->call('setPhoto', selfieDataUrl())->call('submit');

    $pagi = shift('Pagi');

    Livewire::actingAs(User::factory()->create(['outlet' => 'admin']))
        ->test('attendance.⚡dashboard')
        ->set("shiftForm.{$pagi->id}.jam", '10:00')
        ->call('saveShifts');

    expect(Attendance::sole()->late_minutes)->toBe(20);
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

it('offers both shifts to pick from on the absen page', function () {
    $this->actingAs(karyawan())
        ->get('/absen')
        ->assertOk()
        ->assertSee('Masuk shift apa?')
        ->assertSee('Pagi')
        ->assertSee('Siang')
        ->assertSee('Pilih shift dulu');
});

it('shows the running shift once the karyawan has clocked in', function () {
    $user = karyawan();

    absen($user, 'Siang')->call('setPhoto', selfieDataUrl())->call('submit');

    $this->actingAs($user)
        ->get('/absen')
        ->assertOk()
        ->assertSee('Shift Siang (15:00)');
});

it('puts the shift in the csv export', function () {
    $user = karyawan(['name' => 'Budi']);

    Attendance::factory()->create([
        'user_id' => $user->id,
        'shift_id' => shift('Pagi')->id,
        'clock_in_at' => now()->startOfMonth()->setTime(9, 0),
        'clock_out_at' => now()->startOfMonth()->setTime(17, 0),
    ]);

    $csv = $this->actingAs(User::factory()->create(['outlet' => 'admin']))
        ->get(route('attendance.export'))
        ->streamedContent();

    expect($csv)->toContain('Shift')
        ->toContain('Pagi (09:00)');
});

// ── Peran HRD ───────────────────────────────────────────────────────────────

/** Akun HRD: peran disimpan di kolom outlet, sama seperti admin dan marketing. */
function hrd(array $attributes = []): User
{
    return User::factory()->create(array_merge([
        'outlet' => User::OUTLET_HRD,
        'role' => null,
    ], $attributes));
}

it('does not mistake an hrd account for a kasir', function () {
    expect(hrd()->isKasir())->toBeFalse();
});

it('marks an hrd account as able to manage absensi', function () {
    $user = hrd();

    expect($user->isHrd())->toBeTrue()
        ->and($user->canManageAbsensi())->toBeTrue();
});

it('does not let a karyawan whose outlet says hrd manage absensi', function () {
    $user = karyawan(['outlet' => User::OUTLET_HRD]);

    expect($user->isHrd())->toBeFalse()
        ->and($user->canManageAbsensi())->toBeFalse();
});

it('lets hrd open the attendance dashboard', function () {
    $this->actingAs(hrd())
        ->get('/dashboard/absensi')
        ->assertOk();
});

it('lets hrd download the attendance csv', function () {
    $this->actingAs(hrd())
        ->get(route('attendance.export'))
        ->assertOk();
});

it('keeps hrd out of the kasir and sales pages', function (string $path) {
    $this->actingAs(hrd())
        ->get($path)
        ->assertRedirect(route('attendance.dashboard'));
})->with([
    '/store',
    '/checkout/1',
    '/dashboard/machines',
]);

it('sends hrd who opens the sales dashboard back to absensi', function () {
    $this->actingAs(hrd())
        ->get('/dashboard')
        ->assertRedirect(route('attendance.dashboard'));
});

it('sends hrd straight to absensi after login', function () {
    $user = hrd(['name' => 'Rina HRD', 'password' => 'rahasia123']);

    Livewire::test('login.⚡index')
        ->set('name', $user->name)
        ->set('password', 'rahasia123')
        ->call('authenticate')
        ->assertRedirect(route('attendance.dashboard'));
});

it('shows an hrd photo of any karyawan selfie', function () {
    $user = karyawan();

    absen($user)->call('setPhoto', selfieDataUrl())->call('submit');

    $attendance = Attendance::where('user_id', $user->id)->sole();

    $this->actingAs(hrd())
        ->get(route('attendance.photo', [$attendance, 'in']))
        ->assertOk();
});

it('leaves hrd out of the outlet list on the marketing dashboard', function () {
    hrd();

    expect(app(\App\Services\MarketingDashboardAnalytics::class)->outletOptions())
        ->not->toContain(User::OUTLET_HRD);
});

it('hides the sales dashboard link from hrd on the absensi page', function () {
    $this->actingAs(hrd())
        ->get('/dashboard/absensi')
        ->assertDontSee('href="'.route('dashboard').'"', false)
        ->assertSee(route('attendance.monitor'));
});

// ── Pantau kehadiran ────────────────────────────────────────────────────────

it('keeps outlet staff off the monitor page', function () {
    $this->actingAs(User::factory()->create(['outlet' => 'Blok-M']))
        ->get(route('attendance.monitor'))
        ->assertRedirect('/login');
});

it('sends a karyawan who opens the monitor page back to absen', function () {
    $this->actingAs(karyawan())
        ->get(route('attendance.monitor'))
        ->assertRedirect(route('absen'));
});

it('opens the monitor page for hrd and for admin', function (string $outlet) {
    $this->actingAs(User::factory()->create(['outlet' => $outlet, 'role' => null]))
        ->get(route('attendance.monitor'))
        ->assertOk();
})->with([
    'hrd' => 'hrd',
    'admin' => 'admin',
]);

it('lists a karyawan who has not clocked in today as belum absen', function () {
    karyawan(['name' => 'Budi']);

    Livewire::actingAs(hrd())
        ->test('attendance.⚡pantau')
        ->assertSee('Budi')
        ->assertSee('Belum absen');
});

it('shows the clock in time of a karyawan who is still working', function () {
    $user = karyawan(['name' => 'Budi']);

    Attendance::factory()->create([
        'user_id' => $user->id,
        'outlet' => 'Blok-M',
        'clock_in_at' => now()->setTime(9, 0),
        'clock_out_at' => null,
        'late_minutes' => 0,
    ]);

    Livewire::actingAs(hrd())
        ->test('attendance.⚡pantau')
        ->assertSee('Masih kerja')
        ->assertSee('09:00');
});

it('marks a karyawan who clocked in late as telat on the monitor page', function () {
    $user = karyawan(['name' => 'Budi']);

    Attendance::factory()->create([
        'user_id' => $user->id,
        'clock_in_at' => now()->setTime(9, 20),
        'clock_out_at' => null,
        'late_minutes' => 20,
    ]);

    Livewire::actingAs(hrd())
        ->test('attendance.⚡pantau')
        ->assertSee('Telat')
        ->assertSee('20 mnt');
});

it('marks a karyawan who already clocked out as sudah pulang', function () {
    $user = karyawan(['name' => 'Budi']);

    Attendance::factory()->create([
        'user_id' => $user->id,
        'clock_in_at' => now()->setTime(9, 0),
        'clock_out_at' => now()->setTime(17, 0),
        'late_minutes' => 0,
    ]);

    Livewire::actingAs(hrd())
        ->test('attendance.⚡pantau')
        ->assertSee('Sudah pulang')
        ->assertSee('17:00');
});

it('counts the statuses for the summary boxes', function () {
    $hadir = karyawan(['name' => 'Hadir']);
    $telat = karyawan(['name' => 'Telat']);
    karyawan(['name' => 'Bolos']);

    Attendance::factory()->create([
        'user_id' => $hadir->id,
        'clock_in_at' => now()->setTime(9, 0),
        'clock_out_at' => now()->setTime(17, 0),
        'late_minutes' => 0,
    ]);

    Attendance::factory()->create([
        'user_id' => $telat->id,
        'clock_in_at' => now()->setTime(9, 30),
        'clock_out_at' => null,
        'late_minutes' => 30,
    ]);

    $ringkasan = Livewire::actingAs(hrd())
        ->test('attendance.⚡pantau')
        ->instance()
        ->ringkasan();

    expect($ringkasan['total'])->toBe(3)
        ->and($ringkasan['hadir'])->toBe(2)
        ->and($ringkasan['belum'])->toBe(1)
        ->and($ringkasan['telat'])->toBe(1)
        ->and($ringkasan['kerja'])->toBe(1)
        ->and($ringkasan['pulang'])->toBe(1);
});

it('does not count yesterday attendance as present today', function () {
    $user = karyawan(['name' => 'Budi']);

    Attendance::factory()->create([
        'user_id' => $user->id,
        'clock_in_at' => now()->subDay()->setTime(9, 0),
        'clock_out_at' => now()->subDay()->setTime(17, 0),
    ]);

    Livewire::actingAs(hrd())
        ->test('attendance.⚡pantau')
        ->assertSee('Belum absen');
});

it('reads an earlier day when the date is moved back', function () {
    $user = karyawan(['name' => 'Budi']);

    Attendance::factory()->create([
        'user_id' => $user->id,
        'clock_in_at' => now()->subDay()->setTime(9, 0),
        'clock_out_at' => now()->subDay()->setTime(17, 0),
    ]);

    Livewire::actingAs(hrd())
        ->test('attendance.⚡pantau')
        ->set('tanggal', now()->subDay()->format('Y-m-d'))
        ->assertSee('Sudah pulang');
});

it('filters the monitor page by outlet', function () {
    karyawan(['name' => 'Anak Blok M', 'outlet' => 'Blok-M']);
    karyawan(['name' => 'Anak Gandaria', 'outlet' => 'Gandaria City']);

    Livewire::actingAs(hrd())
        ->test('attendance.⚡pantau')
        ->set('outletFilter', 'Gandaria City')
        ->assertSee('Anak Gandaria')
        ->assertDontSee('Anak Blok M');
});

it('hides deactivated karyawan from the monitor page until asked', function () {
    karyawan(['name' => 'Mantan Karyawan', 'is_active' => false]);

    Livewire::actingAs(hrd())
        ->test('attendance.⚡pantau')
        ->assertDontSee('Mantan Karyawan')
        ->set('aktifSaja', false)
        ->assertSee('Mantan Karyawan');
});

// ── Perintah bikin akun HRD ─────────────────────────────────────────────────

it('creates an hrd account from the console', function () {
    $this->artisan('akun:hrd', [
        '--nama' => 'Rina HRD',
        '--email' => 'rina@neophoto.test',
        '--password' => 'rahasia123',
    ])->assertSuccessful();

    $user = User::where('email', 'rina@neophoto.test')->sole();

    expect($user->outlet)->toBe(User::OUTLET_HRD)
        ->and($user->isHrd())->toBeTrue()
        ->and($user->is_active)->toBeTrue()
        ->and(Hash::check('rahasia123', $user->password))->toBeTrue();
});

it('updates the password instead of making a second account on the same email', function () {
    $this->artisan('akun:hrd', [
        '--nama' => 'Rina HRD',
        '--email' => 'rina@neophoto.test',
        '--password' => 'rahasia123',
    ])->assertSuccessful();

    $this->artisan('akun:hrd', [
        '--nama' => 'Rina HRD',
        '--email' => 'rina@neophoto.test',
        '--password' => 'rahasiabaru123',
    ])->assertSuccessful();

    expect(User::where('email', 'rina@neophoto.test')->count())->toBe(1)
        ->and(Hash::check('rahasiabaru123', User::where('email', 'rina@neophoto.test')->sole()->password))
        ->toBeTrue();
});

it('refuses an hrd password shorter than eight characters', function () {
    $this->artisan('akun:hrd', [
        '--nama' => 'Rina HRD',
        '--email' => 'rina@neophoto.test',
        '--password' => 'pendek',
    ])->assertFailed();

    expect(User::where('email', 'rina@neophoto.test')->exists())->toBeFalse();
});
