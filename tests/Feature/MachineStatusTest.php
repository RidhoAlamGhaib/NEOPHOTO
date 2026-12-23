<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    config(['services.booth.key' => 'test-key']);
});

function heartbeat(array $data): Illuminate\Testing\TestResponse
{
    return test()->withHeaders(['X-Api-Key' => 'test-key'])->postJson('/booth/heartbeat', array_merge([
        'machine' => 'NEO-BM-01', 'outlet' => 'Blok-M', 'version' => '2026.12.3',
        'state' => 'idle', 'screen' => 'Siap, layar awal',
        'paper_left' => 420, 'paper_total' => 700, 'printer' => 'Siap', 'printer_ok' => true,
        'disk_free_gb' => 40.8, 'uptime_min' => 12, 'last_session_min' => 7,
    ], $data));
}

test('a booth needs the api key and a machine name to report', function () {
    $this->postJson('/booth/heartbeat', ['machine' => 'NEO-BM-01'])->assertUnauthorized();
    heartbeat(['machine' => ''])->assertUnprocessable();
});

test('admins see which machines run and how much paper is left', function () {
    heartbeat([])->assertOk()->assertJson(['ok' => true]);
    heartbeat(['machine' => 'NEO-G-02', 'outlet' => 'Gancy', 'state' => 'session',
        'screen' => 'Customer: sesi foto', 'paper_left' => 30, 'printer' => 'Siap']);
    heartbeat(['machine' => 'NEO-BM-H02', 'paper_left' => 0, 'printer' => 'Kertas habis', 'printer_ok' => false]);

    $this->actingAs(User::factory()->create(['outlet' => 'admin']))
        ->get(route('machines'))
        ->assertOk()
        ->assertSeeInOrder(['Blok-M', 'NEO-BM-01', 'Siap', '420', '700', 'NEO-BM-H02', 'Perlu dicek', 'Habis', 'Gancy', 'NEO-G-02', 'Ada customer', '30'])
        ->assertSee('Customer: sesi foto')
        ->assertSee('3</b>/ 3 menyala', false)
        ->assertSee('2</b>kertas menipis', false)
        ->assertSee('1</b>printer bermasalah', false)
        ->assertSee('2026.12.3');
});

test('sheets printed through the backup server are shown next to the paper count', function () {
    heartbeat(['paper_left' => 427, 'paper_left_printer' => 420, 'err_count' => 7]);
    heartbeat(['machine' => 'NEO-BM-02', 'paper_left' => 300, 'paper_left_printer' => 300, 'err_count' => 0]);

    $this->actingAs(User::factory()->create(['outlet' => 'admin']))
        ->get(route('machines'))
        ->assertOk()
        ->assertSeeInOrder(['NEO-BM-01', '427', '700', 'Cetak via cadangan', '7 lembar', 'Kertas di printer', '420', 'NEO-BM-02', '300'])
        ->assertSee('Cetak via cadangan', false);

    // A machine without backup prints (or an older app that does not send it): no extra rows.
    heartbeat(['paper_left' => 420, 'paper_left_printer' => null, 'err_count' => null]);
    $this->get(route('machines'))->assertDontSee('Cetak via cadangan');
});

test('a machine that stops reporting shows as off with the time it was last seen', function () {
    heartbeat([]);
    $this->travel(5)->minutes();

    $this->actingAs(User::factory()->create(['outlet' => 'superadmin']))
        ->get(route('machines'))
        ->assertOk()
        ->assertSee('Mati / offline')
        ->assertSee('Terakhir terlihat 5 menit lalu')
        ->assertSee('0</b>/ 1 menyala', false);

    $this->travel(31)->days();
    $this->get(route('machines'))->assertSee('Belum ada mesin yang mengirim status');
});

test('the dashboard box shows the machine cards and reloads them', function () {
    heartbeat(['paper_left' => 12]);

    $html = view('dashboard.partials.machine-status')->render();

    expect($html)->toContain('Kondisi Mesin')
        ->toContain('NEO-BM-01')
        ->toContain('mp-lv-low')
        ->toContain(route('machines.panel'))
        ->toContain(route('machines'));

    $this->actingAs(User::factory()->create(['outlet' => 'Neo Soho']))
        ->get(route('machines.panel'))
        ->assertOk()
        ->assertSee('NEO-BM-01')
        ->assertDontSee('<html', false);
});

test('the marketing dashboard shows the machines too', function () {
    // Columns the live database has but the migrations do not (as in MarketingDashboardTest).
    Schema::table('order_items', fn (Blueprint $table) => $table->unsignedInteger('printType')->nullable());
    Schema::table('orders', fn (Blueprint $table) => $table->string('outlet')->nullable());
    heartbeat([]);

    $this->actingAs(User::factory()->create(['outlet' => 'marketing']))
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Kondisi Mesin')
        ->assertSee('NEO-BM-01');
});

test('every signed-in user can open the machine page, guests cannot', function () {
    heartbeat([]);

    foreach (['marketing', 'Neo Soho', 'admin'] as $outlet) {
        $this->actingAs(User::factory()->create(['outlet' => $outlet]))
            ->get(route('machines'))->assertOk()->assertSee('NEO-BM-01');
    }
    auth()->logout();
    $this->get(route('machines'))->assertRedirect();
    $this->get(route('machines.panel'))->assertRedirect();
});
