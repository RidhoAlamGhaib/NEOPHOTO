<?php

use App\Models\customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function () {
    // Kolom yang hanya ada di database production (schema drift).
    Schema::table('order_items', function (Blueprint $table): void {
        $table->string('printType')->nullable();
        $table->unsignedInteger('printCount')->nullable();
    });

    Schema::table('orders', function (Blueprint $table): void {
        $table->string('outlet')->nullable();
        $table->string('total')->nullable();
        $table->unsignedBigInteger('promo_id')->nullable();
    });

    $this->actingAs(User::factory()->create(['outlet' => 'admin']));
});

/** Satu pesanan lunas di outlet dan tanggal tertentu. */
function pesanan(string $outlet, string $date, int $total = 150000): Order
{
    $nomor = Order::count() + 1;

    $pelanggan = customer::create([
        'name' => "Pelanggan {$nomor}",
        'email' => "pelanggan{$nomor}@neophoto.test",
        'telp' => '0812'.str_pad((string) $nomor, 6, '0', STR_PAD_LEFT),
    ]);

    return Order::create([
        'customer_id' => $pelanggan->id,
        'outlet' => $outlet,
        'total' => $total,
        'status' => 'paid',
        'order-UC' => "UC{$nomor}",
        'apprcode' => '',
        'created_at' => $date,
        'updated_at' => $date,
    ]);
}

/** @return array<string, mixed> */
function matriksEkspor(): array
{
    return Livewire::test('dashboard.⚡index')->instance()->exportMatrix();
}

it('gives one cell per outlet on every date, in the same order as the outlet list', function () {
    pesanan('Blok-M', now()->subDay()->format('Y-m-d H:i:s'));
    pesanan('Gandaria City', now()->format('Y-m-d H:i:s'));

    $matrix = matriksEkspor();

    expect($matrix['outlets'])->toBe(['Blok-M', 'Gandaria City'])
        ->and($matrix['rows'])->toHaveCount(7);

    foreach ($matrix['rows'] as $row) {
        expect($row['cells'])->toHaveCount(count($matrix['outlets']));
    }
});

it('counts customers and money against the right outlet and date', function () {
    $hariIni = now()->format('Y-m-d H:i:s');

    pesanan('Blok-M', $hariIni, 150000);
    pesanan('Blok-M', $hariIni, 250000);
    pesanan('Gandaria City', $hariIni, 300000);

    $matrix = matriksEkspor();
    $terakhir = end($matrix['rows']);

    $blokM = $terakhir['cells'][array_search('Blok-M', $matrix['outlets'], true)];
    $gandaria = $terakhir['cells'][array_search('Gandaria City', $matrix['outlets'], true)];

    expect($blokM['daily'])->toBe(2)
        ->and($blokM['settle'])->toBe(400000.0)
        ->and($gandaria['daily'])->toBe(1)
        ->and($gandaria['settle'])->toBe(300000.0);
});

it('fills a day with no orders with zeroes instead of dropping the column', function () {
    pesanan('Blok-M', now()->format('Y-m-d H:i:s'));

    $matrix = matriksEkspor();
    $pertama = $matrix['rows'][0];

    expect($pertama['cells'])->toHaveCount(1)
        ->and($pertama['cells'][0])->toBe(['daily' => 0, 'settle' => 0.0, 'mtd' => 0]);
});

it('labels every row with its date and Indonesian day name', function () {
    pesanan('Blok-M', '2026-12-24 10:00:00');

    $this->travelTo('2026-12-24 12:00:00');

    $matrix = matriksEkspor();
    $terakhir = end($matrix['rows']);

    expect($terakhir['date'])->toBe('24-Dec-26')
        ->and($terakhir['day'])->toBe('Kamis');
});

it('hands the export buttons their data instead of making them read the table', function () {
    pesanan('Blok-M', now()->format('Y-m-d H:i:s'));

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('id="crosstab-data"', false)
        ->assertSee('data-matrix=', false)
        ->assertSee('class="crosstab"', false);
});

it('no longer shows the settlement report on the dashboard', function () {
    $this->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Settlement Report')
        ->assertDontSee('wire:model.live="settlementDate"', false);
});
