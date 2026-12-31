<?php

use App\Models\User;
use App\Services\DashboardAccess;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function () {
    foreach (['printType', 'printCount'] as $column) {
        if (! Schema::hasColumn('order_items', $column)) {
            Schema::table('order_items', fn (Blueprint $table) => $table->unsignedInteger($column)->nullable());
        }
    }
    foreach (['outlet' => 'string', 'total' => 'decimal'] as $column => $type) {
        if (! Schema::hasColumn('orders', $column)) {
            Schema::table('orders', fn (Blueprint $table) => $table->{$type}($column)->nullable());
        }
    }
    Http::fake();
});

function office(string $role, array $attributes = []): User
{
    return User::factory()->create(['outlet' => $role] + $attributes);
}

// ── What each role sees before anyone changes anything (same as before this page) ──

test('admin sees every part of the dashboard, but not the superadmin pages', function () {
    $this->actingAs(office('admin'))->get(route('dashboard'))
        ->assertOk()
        ->assertSee('id="kondisi-mesin"', false)
        ->assertSee('id="sisa-kode-cgv"', false)
        ->assertSee('id="marketing-insights"', false)
        ->assertSee('id="generate-kode"', false)
        ->assertSee('id="penjualan"', false)
        ->assertSee('id="customer-outlet"', false)
        ->assertSee('id="status-server"', false)
        ->assertDontSee('Pengguna Kantor')
        ->assertDontSee('Hak Akses Dashboard');
});

test('marketing sees machines, CGV codes and insights, not sales, orders or servers', function () {
    $this->actingAs(office('marketing'))->get(route('dashboard'))
        ->assertOk()
        ->assertSee('id="kondisi-mesin"', false)
        ->assertSee('id="sisa-kode-cgv"', false)
        ->assertSee('id="marketing-insights"', false)
        ->assertDontSee('id="generate-kode"', false)
        ->assertDontSee('id="penjualan"', false)
        ->assertDontSee('id="customer-outlet"', false)
        ->assertDontSee('id="status-server"', false);
});

test('the dashboard data a role may not see is not even loaded', function () {
    $this->actingAs(office('marketing'));

    Livewire::test('dashboard.⚡index')
        ->assertSet('servers', [])
        ->assertSet('rows', [])
        ->assertSet('outletList', []);
});

test('hrd still goes straight to the attendance report', function () {
    $this->actingAs(office(User::OUTLET_HRD))->get(route('dashboard'))
        ->assertRedirect(route('attendance.dashboard'));
});

test('superadmin sees everything plus the settings pages in the sidebar', function () {
    $this->actingAs(office('superadmin'))->get(route('dashboard'))
        ->assertOk()
        ->assertSee('id="status-server"', false)
        ->assertSee('Pengguna Kantor')
        ->assertSee('Hak Akses Dashboard');
});

// ── Only superadmin manages accounts and access ─────────────────────────────

test('only superadmin opens the users and access pages', function (string $role) {
    $this->actingAs(office($role));

    $this->get(route('office-users.index'))->assertRedirect(route('dashboard'));
    $this->get(route('dashboard-access.index'))->assertRedirect(route('dashboard'));
    $this->post(route('office-users.store'), [])->assertForbidden();
    $this->put(route('dashboard-access.update'), [])->assertForbidden();
})->with(['admin', 'marketing', User::OUTLET_HRD, User::OUTLET_KEY_GENERATOR]);

test('kasir and karyawan accounts never get in', function () {
    $this->actingAs(User::factory()->create(['outlet' => 'Blok M']))
        ->get(route('office-users.index'))->assertRedirect('/login');
    $this->actingAs(User::factory()->create(['outlet' => 'Blok M', 'role' => User::ROLE_KARYAWAN]))
        ->get(route('dashboard-access.index'))->assertRedirect(route('absen'));
});

test('the users page lists office accounts only', function () {
    office('marketing', ['name' => 'Dimas Marketing']);
    User::factory()->create(['outlet' => 'Blok M', 'name' => 'Kasir Blok M']);
    User::factory()->create(['outlet' => 'Blok M', 'role' => User::ROLE_KARYAWAN, 'name' => 'Karyawan Absen']);

    $this->actingAs(office('superadmin', ['name' => 'Boss']))->get(route('office-users.index'))
        ->assertOk()
        ->assertSee('Dimas Marketing')
        ->assertSee('Boss')
        ->assertDontSee('Kasir Blok M')
        ->assertDontSee('Karyawan Absen');
});

test('superadmin creates an office account that can log in', function () {
    $this->actingAs(office('superadmin'))->post(route('office-users.store'), [
        'name' => 'Ayu HRD', 'email' => 'Ayu@Neophoto.test', 'phone' => '0812', 'outlet' => User::OUTLET_HRD,
        'password' => 'rahasia123', 'password_confirmation' => 'rahasia123', 'is_active' => '1',
    ])->assertRedirect(route('office-users.index'))->assertSessionHas('status');

    $user = User::where('email', 'ayu@neophoto.test')->firstOrFail();
    expect($user->outlet)->toBe(User::OUTLET_HRD)
        ->and($user->role)->toBeNull()
        ->and($user->is_active)->toBeTrue()
        ->and(Hash::check('rahasia123', $user->password))->toBeTrue();
});

test('an account is refused a non-office role, a taken email and a short password', function () {
    office('admin', ['email' => 'dipakai@neophoto.test']);

    $this->actingAs(office('superadmin'))->post(route('office-users.store'), [
        'name' => 'Kasir Palsu', 'email' => 'dipakai@neophoto.test', 'outlet' => 'Blok M',
        'password' => 'pendek', 'password_confirmation' => 'pendek',
    ])->assertSessionHasErrors(['email', 'outlet', 'password']);
});

test('superadmin edits an account and leaves the password when it is left empty', function () {
    $user = office('marketing', ['name' => 'Lama', 'password' => 'passwordlama']);

    $this->actingAs(office('superadmin'))->put(route('office-users.update', $user), [
        'name' => 'Baru', 'email' => $user->email, 'outlet' => 'admin', 'password' => '', 'is_active' => '1',
    ])->assertRedirect(route('office-users.index'));

    $user->refresh();
    expect($user->name)->toBe('Baru')->and($user->outlet)->toBe('admin')
        ->and(Hash::check('passwordlama', $user->password))->toBeTrue();
});

test('a superadmin cannot take away their own superadmin role', function () {
    $me = office('superadmin');

    $this->actingAs($me)->put(route('office-users.update', $me), [
        'name' => $me->name, 'email' => $me->email, 'outlet' => 'admin', 'is_active' => '1',
    ])->assertSessionHasErrors('outlet');

    expect($me->refresh()->outlet)->toBe('superadmin');
});

test('a karyawan account cannot be edited from the office users page', function () {
    $karyawan = User::factory()->create(['outlet' => 'hrd', 'role' => User::ROLE_KARYAWAN]);

    $this->actingAs(office('superadmin'))->put(route('office-users.update', $karyawan), [
        'name' => 'x', 'email' => 'x@x.test', 'outlet' => 'admin', 'is_active' => '1',
    ])->assertNotFound();
});

test('a deactivated account can no longer open the dashboard or log in', function () {
    $user = office('marketing', ['name' => 'dimas-mkt']);

    $this->actingAs(office('superadmin'))->patch(route('office-users.toggle', $user))->assertSessionHas('status');
    expect($user->refresh()->is_active)->toBeFalse();

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect('/login');

    auth()->logout();
    Livewire::test('login.⚡index')
        ->set('email', 'dimas-mkt')->set('password', 'password')
        ->call('authenticate')
        ->assertHasErrors('email');
    $this->assertGuest();
});

test('superadmin cannot deactivate their own account', function () {
    $me = office('superadmin');

    $this->actingAs($me)->patch(route('office-users.toggle', $me))->assertSessionHasErrors('toggle');
    expect($me->refresh()->is_active)->not->toBeFalse();
});

// ── Ticks per role and exceptions per person ────────────────────────────────

test('unticking a part hides it from the role and refuses its link', function () {
    $marketing = office('marketing');
    $matrix = app(DashboardAccess::class)->roleMatrix();
    $matrix['marketing'] = array_values(array_diff($matrix['marketing'], ['machines', 'export_orders']));

    $this->actingAs(office('superadmin'))->put(route('dashboard-access.update'), ['sections' => $matrix])
        ->assertSessionHas('status');

    $this->actingAs($marketing)->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('id="kondisi-mesin"', false)
        ->assertSee('id="sisa-kode-cgv"', false);
    $this->get(route('orders.export'))->assertRedirect(route('dashboard'));
});

test('ticking a part opens it for the role', function () {
    $hrd = office(User::OUTLET_HRD);
    $matrix = app(DashboardAccess::class)->roleMatrix();
    $matrix['hrd'][] = 'sales_summary';

    $this->actingAs(office('superadmin'))->put(route('dashboard-access.update'), ['sections' => $matrix]);

    $this->actingAs($hrd)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('id="penjualan"', false)
        ->assertDontSee('Orders</h4>', false);
});

test('unknown parts and roles cannot be ticked', function () {
    $this->actingAs(office('superadmin'))
        ->put(route('dashboard-access.update'), ['sections' => ['admin' => ['users']]])
        ->assertSessionHasErrors('sections.admin.0');
});

test('an exception lets one person see a part their role does not', function () {
    $dimas = office('marketing');
    $other = office('marketing');

    $this->actingAs(office('superadmin'))->post(route('dashboard-access.exceptions.store'), [
        'user_id' => $dimas->id, 'section' => 'server_status', 'allowed' => '1',
    ])->assertSessionHas('status');

    $this->actingAs($dimas)->get(route('dashboard'))->assertSee('id="status-server"', false);
    $this->actingAs($other)->get(route('dashboard'))->assertDontSee('id="status-server"', false);
});

test('an exception can hide a part from one person, and removing it gives it back', function () {
    $sinta = office('admin');
    $boss = office('superadmin');

    $this->actingAs($boss)->post(route('dashboard-access.exceptions.store'), [
        'user_id' => $sinta->id, 'section' => 'server_status', 'allowed' => '0',
    ]);
    $this->actingAs($sinta)->get(route('dashboard'))->assertDontSee('id="status-server"', false);

    $id = app(DashboardAccess::class)->exceptions()->first()->id;
    $this->actingAs($boss)->delete(route('dashboard-access.exceptions.destroy', $id))->assertSessionHas('status');

    $this->actingAs($sinta)->get(route('dashboard'))->assertSee('id="status-server"', false);
});

test('livewire actions are refused for parts the person may not see', function (string $action, array $args) {
    $this->actingAs(office(User::OUTLET_KEY_GENERATOR));

    Livewire::test('dashboard.⚡index')->call($action, ...$args)->assertForbidden();
})->with([
    'check servers' => ['checkAll', []],
    'update frames' => ['updateFrame', []],
    'regenerate a code' => ['regenerate', [1]],
    'export orders' => ['exportOrdersExcel', []],
]);

test('superadmin pages render', function () {
    $marketing = office('marketing', ['name' => 'Dimas']);
    app(DashboardAccess::class)->setException($marketing, 'export_orders', false);

    $this->actingAs(office('superadmin'))->get(route('dashboard-access.index'))
        ->assertOk()
        ->assertSee('Siapa lihat apa: per peran')
        ->assertSee('name="sections[marketing][]" value="machines"', false)
        ->assertSee('Dimas')
        ->assertSee('tidak boleh');
    $this->get(route('office-users.index', ['edit' => $marketing->id]))
        ->assertOk()
        ->assertSee('Ubah pengguna: Dimas');
});
