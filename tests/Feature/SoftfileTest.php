<?php

use App\Models\CustomerMembership;
use App\Models\SoftfileSession;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config([
        'services.booth.key' => 'test-key',
        'services.softfile.api_key' => 'drive-key',
        'services.softfile.days' => 3,
        'services.softfile.hold_days' => 90,
    ]);
});

function softfileRegister(array $data = []): Illuminate\Testing\TestResponse
{
    return test()->withHeaders(['X-Api-Key' => 'test-key'])->postJson('/booth/softfile', array_merge([
        'code' => 'Ab3dE5gH', 'folder_id' => 'FOLDER_abcdefghij123', 'session_id' => 'NEO-20261207_101010-ab12',
        'booth_name' => 'NEO-BM-01', 'outlet' => 'Blok M',
    ], $data));
}

function fakeDrive(): void
{
    Http::fake([
        'www.googleapis.com/*' => function ($request) {
            $q = (string) ($request->data()['q'] ?? '');

            return str_contains($q, "'SUB_individual_000'")
                ? Http::response(['files' => [
                    ['id' => 'IMG_ind_02_xxxxxxx', 'name' => 'foto_02.jpg', 'mimeType' => 'image/jpeg'],
                    ['id' => 'IMG_ind_01_xxxxxxx', 'name' => 'foto_01_dipilih-1.jpg', 'mimeType' => 'image/jpeg'],
                ]])
                : Http::response(['files' => [
                    ['id' => 'IMG_strip_xxxxxxxx', 'name' => 'foto.png', 'mimeType' => 'image/png'],
                    ['id' => 'VID_bts_xxxxxxxxxx', 'name' => 'behind-the-scene.mp4', 'mimeType' => 'video/mp4'],
                    ['id' => 'TXT_thanks_xxxxxxx', 'name' => 'thank_you.png', 'mimeType' => 'image/png'],
                    ['id' => 'SUB_individual_000', 'name' => 'foto-individu', 'mimeType' => 'application/vnd.google-apps.folder'],
                ]]);
        },
    ]);
}

function member(): CustomerMembership
{
    return CustomerMembership::create([
        'name' => 'Rina Ayu', 'email' => 'rina@example.com', 'phone' => '08123456789',
        'password' => Hash::make('rahasia123'), 'email_verified_at' => now(),
    ]);
}

test('the booth registers a session folder and gets the page link', function () {
    $this->postJson('/booth/softfile', ['code' => 'Ab3dE5gH'])->assertUnauthorized();

    softfileRegister()->assertOk()->assertJson(['ok' => true, 'code' => 'Ab3dE5gH', 'duplicate' => false])
        ->assertJsonPath('url', route('softfile.show', 'Ab3dE5gH'));
    softfileRegister()->assertOk()->assertJson(['duplicate' => true]);
    softfileRegister(['folder_id' => 'OTHER_folder_99999'])->assertStatus(409);
    softfileRegister(['code' => 'bad!'])->assertUnprocessable();

    $row = SoftfileSession::firstOrFail();
    expect($row->machine)->toBe('NEO-BM-01')
        ->and($row->expires_at->diffInHours(now()->addDays(3), true))->toBeLessThan(1);
});

test('a late registration counts the free days from the session itself', function () {
    softfileRegister(['created_ts' => now()->subDays(2)->getTimestamp()])->assertOk();

    expect(SoftfileSession::firstOrFail()->expires_at->diffInHours(now()->addDay(), true))->toBeLessThan(1);
});

test('the page shows the photos, videos and the time left', function () {
    fakeDrive();
    softfileRegister();

    $this->get('/s/Ab3dE5gH')->assertOk()
        ->assertSee('Foto kamu')
        ->assertSee('Dihapus <b>', false)
        ->assertSeeInOrder(['Foto cetak', 'Video', 'Behind the scene', 'Foto individu', 'Foto 1', 'Dipilih', 'Foto 2'])
        ->assertSee('lh3.googleusercontent.com/d/IMG_strip_xxxxxxxx', false)
        ->assertSee('drive.usercontent.google.com/download?id=VID_bts_xxxxxxxxxx', false)
        ->assertDontSee('TXT_thanks_xxxxxxx')
        ->assertSee('Simpan sesi ini sampai')
        ->assertSee('3 bulan')
        ->assertSee('Daftar member');
});

test('an unknown code waits for the booth, an old one says it is removed', function () {
    $this->get('/s/Zz9Yy8Xx')->assertNotFound()->assertSee('disiapkan');

    softfileRegister();
    $this->travel(4)->days();
    $this->get('/s/Ab3dE5gH')->assertOk()->assertSee('sudah dihapus')->assertDontSee('Dihapus <b>', false);
});

test('a logged in member keeps the session for three months', function () {
    fakeDrive();
    softfileRegister();
    $member = member();

    $this->actingAs($member, 'member')->get('/s/Ab3dE5gH')->assertOk()->assertSee('Simpan 3 bulan ke akun Rina Ayu');
    $this->actingAs($member, 'member')->post('/s/Ab3dE5gH/simpan')->assertRedirect('/s/Ab3dE5gH');

    $row = SoftfileSession::firstOrFail();
    expect($row->member_id)->toBe($member->id)
        ->and($row->held_until->diffInHours(now()->addDays(90), true))->toBeLessThan(1);

    $this->travel(10)->days();
    $this->actingAs($member, 'member')->get('/s/Ab3dE5gH')->assertOk()
        ->assertSee('Tersimpan sampai')->assertDontSee('Dihapus otomatis dalam');
    Storage::fake('local')->put('members/profile-pictures/default.jpg', UploadedFile::fake()->image('d.jpg')->getContent());
    $this->actingAs($member, 'member')->get(route('members.index'))->assertOk()->assertSee('Foto tersimpan');
});

test('a guest who logs in from the page comes back and the session is kept', function () {
    fakeDrive();
    softfileRegister();
    member();

    $this->get('/s/Ab3dE5gH')->assertOk();
    $this->post(route('membership.login'), ['email' => '0812-3456-789', 'password' => 'rahasia123', 'return_to' => '/s/Ab3dE5gH'])
        ->assertRedirect('/s/Ab3dE5gH');
    $this->get('/s/Ab3dE5gH')->assertOk()->assertSee('Tersimpan sampai');

    expect(SoftfileSession::firstOrFail()->held_until)->not->toBeNull();
});

test('return_to only accepts the soft file page', function () {
    member();

    $this->post(route('membership.login'), ['email' => 'rina@example.com', 'password' => 'rahasia123', 'return_to' => 'https://evil.example/s/Ab3dE5gH'])
        ->assertRedirect(route('index'));
    Auth::guard('member')->logout();
});

test('the booth gets the due folders and never a held one', function () {
    softfileRegister();
    softfileRegister(['code' => 'Held1234', 'folder_id' => 'FOLDER_held_000000']);
    softfileRegister(['code' => 'Other123', 'folder_id' => 'FOLDER_other_00000', 'booth_name' => 'NEO-G-02']);
    SoftfileSession::where('code', 'Held1234')->update(['held_until' => now()->addDays(90)]);

    $due = fn (array $deleted = []) => $this->withHeaders(['X-Api-Key' => 'test-key'])
        ->postJson('/booth/softfile/due', ['booth_name' => 'NEO-BM-01', 'deleted' => $deleted]);

    $due()->assertOk()->assertJson(['due' => [], 'held' => ['FOLDER_held_000000']]);

    $this->travel(4)->days();
    $due()->assertOk()->assertJson(['due' => ['FOLDER_abcdefghij123']]);   // the other booth's: its own job

    $this->travel(3)->days();
    $due()->assertJsonCount(2, 'due');                                        // left for 2+ days: anyone

    $due(['FOLDER_abcdefghij123', 'FOLDER_held_000000'])->assertOk()->assertJson(['due' => ['FOLDER_other_00000']]);
    expect(SoftfileSession::where('code', 'Ab3dE5gH')->value('deleted_at'))->not->toBeNull()
        ->and(SoftfileSession::where('code', 'Held1234')->value('deleted_at'))->toBeNull();
});

/** Pesanan yang dibayar di booth untuk sesi yang sama dengan softfileRegister(). */
function orderForSession(string $sessionId = 'NEO-20261207_101010-ab12'): void
{
    $customerId = DB::table('customers')->insertGetId([
        'name' => 'Budi Santoso', 'email' => 'budi@contoh.test', 'telp' => '08990001111',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    DB::table('orders')->insert([
        'customer_id' => $customerId, 'status' => 'paid', 'order-UC' => $sessionId,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

test('the member form is filled from the contact on this session order', function () {
    fakeDrive();
    softfileRegister();
    orderForSession();

    $this->get('/s/Ab3dE5gH')->assertOk()
        ->assertSee('Diisi dari data pesanan sesi ini')
        ->assertSee('value="Budi Santoso"', false)
        ->assertSee('value="budi@contoh.test"', false)
        ->assertSee('value="08990001111"', false);
});

test('a session without a matching order leaves the member form empty', function () {
    fakeDrive();
    softfileRegister();
    orderForSession('NEO-20261207_999999-zz99');

    $this->get('/s/Ab3dE5gH')->assertOk()
        ->assertDontSee('Diisi dari data pesanan sesi ini')
        ->assertDontSee('budi@contoh.test');
});

test('a signed in member never sees the contact of the order', function () {
    fakeDrive();
    softfileRegister();
    orderForSession();

    $this->actingAs(member(), 'member')->get('/s/Ab3dE5gH')->assertOk()
        ->assertDontSee('budi@contoh.test')
        ->assertDontSee('08990001111');
});

test('the page tells the customer to look in the spam folder', function () {
    fakeDrive();
    softfileRegister();

    $this->get('/s/Ab3dE5gH')->assertOk()
        ->assertSee('cek folder')
        ->assertSee('Promosi');
});

test('a guest can register from the soft file page and the session is kept', function () {
    Notification::fake();
    fakeDrive();
    softfileRegister();
    orderForSession();

    // Form itu harus mengirim semua yang divalidasi, konfirmasi password termasuk.
    $this->get('/s/Ab3dE5gH')->assertOk()->assertSee('name="password_confirmation"', false);

    $this->post(route('membership.register'), [
        'name' => 'Budi Santoso',
        'email' => 'budi@contoh.test',
        'phone' => '08990001111',
        'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123',
        'return_to' => '/s/Ab3dE5gH',
    ])->assertRedirect('/s/Ab3dE5gH')->assertSessionHasNoErrors();

    $kode = null;
    Notification::assertSentOnDemand(
        App\Notifications\MembershipEmailVerificationCode::class,
        function ($notification) use (&$kode): bool {
            $kode = $notification->code;

            return true;
        }
    );

    $this->post(route('membership.verify-email'), [
        'email' => 'budi@contoh.test', 'code' => $kode, 'return_to' => '/s/Ab3dE5gH',
    ])->assertRedirect('/s/Ab3dE5gH')->assertSessionHasNoErrors();

    expect(CustomerMembership::query()->where('email', 'budi@contoh.test')->exists())->toBeTrue();

    $this->get('/s/Ab3dE5gH')->assertOk();
    expect(SoftfileSession::firstOrFail()->held_until)->not->toBeNull();
});
