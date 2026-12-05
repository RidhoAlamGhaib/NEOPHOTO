<?php

use App\Models\User;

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

test('the admin dashboard box lists the machines', function () {
    heartbeat(['paper_left' => 12]);

    $html = view('dashboard.partials.machine-status')->render();

    expect($html)->toContain('Kondisi Mesin')
        ->toContain('NEO-BM-01')
        ->toContain('text-warning fw-bold">12<')
        ->toContain(route('machines'));
});

test('marketing and outlet staff cannot open the machine page', function () {
    $this->actingAs(User::factory()->create(['outlet' => 'marketing']))
        ->get(route('machines'))->assertRedirect(route('dashboard'));
    $this->actingAs(User::factory()->create(['outlet' => 'Neo Soho']))
        ->get(route('machines'))->assertRedirect('/login');
});
