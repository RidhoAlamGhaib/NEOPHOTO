<?php

use App\Models\customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\product;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function () {
    Schema::table('order_items', function (Blueprint $table): void {
        $table->string('printType')->nullable();
        $table->unsignedInteger('printCount')->nullable();
    });

    // Kolom yang hanya ada di database production (schema drift).
    Schema::table('orders', function (Blueprint $table): void {
        $table->string('outlet')->nullable();
        $table->string('total')->nullable();
        $table->unsignedBigInteger('promo_id')->nullable();
    });

    product::create(['id' => 4, 'name' => 'High Angle', 'type' => '104', 'price' => '60000']);

    $this->actingAs(User::factory()->create(['outlet' => 'Neo Soho']));
});

test('manual generation stores a nine digit code on a manual order', function () {
    Livewire::test('dashboard.⚡index')
        ->set('manualGenerationType', '104')
        ->set('manualGenerationCount', 2)
        ->call('generateManualCodes')
        ->assertSet('manualGenerationMessage', 'Kode berhasil dibuat dan langsung bisa dipakai di booth.');

    $item = OrderItem::firstOrFail();

    expect($item->code)->toMatch('/^\d{9}$/');
    expect((int) $item->printCount)->toBe(2);
    expect($item->printType)->toBe('104');

    expect(Order::firstOrFail()->status)->toBe('manual');
});

test('manual orders stay out of the paid sales figures', function () {
    Livewire::test('dashboard.⚡index')
        ->set('manualGenerationType', '104')
        ->set('manualGenerationCount', 1)
        ->call('generateManualCodes');

    expect(Order::where('status', 'paid')->count())->toBe(0);
});

test('manual generation never reuses an existing code', function () {
    $component = Livewire::test('dashboard.⚡index')->set('manualGenerationType', '104');

    foreach (range(1, 8) as $ignored) {
        $component->set('manualGenerationCount', 1)->call('generateManualCodes');
    }

    $codes = OrderItem::pluck('code');

    expect($codes)->toHaveCount(8);
    expect($codes->unique())->toHaveCount(8);
});

test('manual generation reuses one placeholder customer', function () {
    $component = Livewire::test('dashboard.⚡index')->set('manualGenerationType', '104');

    $component->set('manualGenerationCount', 1)->call('generateManualCodes');
    $component->set('manualGenerationCount', 1)->call('generateManualCodes');

    expect(Order::pluck('customer_id')->unique())->toHaveCount(1);
});

test('the booth accepts a manual code', function () {
    config(['services.booth.key' => 'test-key']);

    Livewire::test('dashboard.⚡index')
        ->set('manualGenerationType', '104')
        ->set('manualGenerationCount', 3)
        ->call('generateManualCodes');

    $code = OrderItem::firstOrFail()->code;

    $this->withHeader('X-Api-Key', 'test-key')
        ->postJson('/booth/coupon', ['code' => $code])
        ->assertOk()
        ->assertJson(['valid' => true, 'print_type' => '104', 'print_count' => 3]);
});

test('the booth still rejects a code on a pending order', function () {
    config(['services.booth.key' => 'test-key']);

    $customer = customer::create(['name' => 'Pending', 'telp' => '08990001111']);

    $order = Order::create(['customer_id' => $customer->id, 'status' => 'pending', 'order-UC' => 'pending-test']);
    OrderItem::create([
        'order_id' => $order->id,
        'product_id' => 4,
        'printType' => '104',
        'printCount' => 1,
        'code' => '555555555',
    ]);

    $this->withHeader('X-Api-Key', 'test-key')
        ->postJson('/booth/coupon', ['code' => '555555555'])
        ->assertStatus(409)
        ->assertJson(['valid' => false, 'reason' => 'not_paid']);
});
