<?php

use App\Models\customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\CgvCodeStock;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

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
    Carbon::setTestNow('2026-12-31 10:00:00');
    Product::create(['id' => 1, 'name' => 'Standar 2 Lembar', 'type' => '101', 'price' => '50000']);
    Product::create(['id' => 4, 'name' => 'High Angle', 'type' => '104', 'price' => '60000']);
});

/**
 * $total codes of $productId for $site; the first $used are used, $recent of them in the last 7 days.
 */
function cgvCodes(string $site, int $productId, int $total, int $used = 0, int $recent = 0, string $prefix = 'site-'): void
{
    $customer = customer::firstOrCreate(['name' => $site], ['telp' => '0800'.crc32($site)]);
    for ($i = 0; $i < $total; $i++) {
        $code = sprintf('%u%03d%d', crc32($site.$productId), $i, $productId);
        $order = Order::create(['customer_id' => $customer->id, 'status' => 'manual', 'order-UC' => $prefix.$code]);
        OrderItem::create([
            'order_id' => $order->id, 'product_id' => $productId, 'code' => $code, 'printCount' => 1,
            'used_at' => $i < $used ? Carbon::now()->subDays($i < $recent ? 1 : 20) : null,
        ]);
    }
}

test('codes left per site and product, most urgent first', function () {
    cgvCodes('Aeon Mall JGC', 1, 100, used: 10, recent: 10);   // 90 left, ~1.4 a day: safe
    cgvCodes('Aeon Mall JGC', 4, 10, used: 9);                 // 1 left: urgent
    cgvCodes('BEC Mall', 1, 60, used: 15, recent: 15);         // 45 left: send soon
    cgvCodes('Depok Mall', 1, 3, used: 3);                     // none left
    cgvCodes('Grand Indonesia', 1, 200);                       // untouched: safe
    cgvCodes('Web customer', 1, 5, prefix: 'ORD-');            // not a CGV code

    $sites = app(CgvCodeStock::class)->sites();

    expect(array_column($sites, 'site'))->toBe(['Depok Mall', 'Aeon Mall JGC', 'BEC Mall', 'Grand Indonesia'])
        ->and(array_column($sites, 'level'))->toBe(['empty', 'urgent', 'low', 'ok']);

    $aeon = $sites[1];
    expect($aeon['left'])->toBe(91)
        ->and($aeon['products'][0])->toMatchArray(['product' => 'High Angle', 'total' => 10, 'used' => 9, 'left' => 1, 'level' => 'urgent'])
        ->and($aeon['products'][1])->toMatchArray(['product' => 'Standar 2 Lembar', 'left' => 90, 'used_7d' => 10, 'days_left' => 63, 'level' => 'ok']);
    expect($sites[2]['products'][0])->toMatchArray(['left' => 45, 'used_7d' => 15, 'days_left' => 21, 'level' => 'low']);
});

test('a site that will run out within three days is urgent even with codes left', function () {
    cgvCodes('Jwalk Mall', 1, 130, used: 70, recent: 70);      // 60 left, 10 a day: gone in 6 days
    cgvCodes('Central Park', 1, 300, used: 280, recent: 280);  // 20 left, 40 a day: gone tomorrow

    $sites = app(CgvCodeStock::class)->sites();

    expect($sites[0])->toMatchArray(['site' => 'Central Park', 'level' => 'urgent'])
        ->and($sites[0]['products'][0]['days_left'])->toBe(0)
        ->and($sites[1])->toMatchArray(['site' => 'Jwalk Mall', 'level' => 'low']);
});

test('the text to send lists only the sites that need codes', function () {
    cgvCodes('Depok Mall', 1, 3, used: 3);
    cgvCodes('BEC Mall', 1, 60, used: 15, recent: 15);
    cgvCodes('Grand Indonesia', 1, 200);
    $stock = app(CgvCodeStock::class);

    $message = $stock->message($stock->sites());

    expect($message)->toContain('Sisa kode CGV per 31 Dec 2026')
        ->toContain('- Depok Mall, Standar 2 Lembar: sisa 0 kode [HABIS]')
        ->toContain('- BEC Mall, Standar 2 Lembar: sisa 45 kode (habis ±21 hari lagi) [Perlu kirim]')
        ->not->toContain('Grand Indonesia');
    cgvCodes('Central Park', 1, 300, used: 280, recent: 280);
    expect($stock->message($stock->sites()))->toContain('- Central Park, Standar 2 Lembar: sisa 20 kode (habis hari ini) [URGENT]');
    expect($stock->message([]))->toBe('');
});

test('the dashboard shows the CGV codes box', function () {
    cgvCodes('Depok Mall', 1, 3, used: 3);
    cgvCodes('Grand Indonesia', 1, 200);

    $this->actingAs(User::factory()->create(['outlet' => 'marketing']))
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['Sisa Kode CGV', 'Depok Mall', 'Habis', 'Grand Indonesia', 'Aman'])
        ->assertSee('cg-card cg-empty', false)
        ->assertSee('Teks untuk dikirim');
});

test('without CGV codes the box says so', function () {
    expect(view('dashboard.partials.cgv-codes')->render())->toContain('Belum ada kode CGV');
});
