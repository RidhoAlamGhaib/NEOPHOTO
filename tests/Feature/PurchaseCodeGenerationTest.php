<?php

use App\Models\customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\product;
use App\Services\TransactionCodeGenerator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function () {
    Schema::table('order_items', function (Blueprint $table): void {
        $table->string('printType')->nullable();
        $table->unsignedInteger('printCount')->nullable();
    });
});

test('purchase generates codes for every selected product', function () {
    $customer = customer::create(['name' => 'Purchase Test', 'telp' => '08123456789']);
    $order = Order::create([
        'customer_id' => $customer->id,
        'order-UC' => 'purchase-test',
    ]);
    $firstProduct = product::create(['name' => 'First print', 'type' => '101', 'price' => '0']);
    $secondProduct = product::create(['name' => 'Second print', 'type' => '103', 'price' => '0']);
    $firstItem = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $firstProduct->id,
        'printType' => '101',
        'printCount' => 1,
    ]);
    $secondItem = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $secondProduct->id,
        'printType' => '103',
        'printCount' => 1,
    ]);

    // Kode dibuat di website sendiri, tidak lagi menembak generate server.
    Http::preventStrayRequests();

    $generated = Livewire::new('purchase.⚡create')->puppet($order->id);

    expect($generated)->toBeTrue();
    expect(Http::recorded())->toHaveCount(0);

    $firstCode = $firstItem->fresh()->code;
    $secondCode = $secondItem->fresh()->code;

    expect($firstCode)->toMatch('/^\d{9}$/');
    expect($secondCode)->toMatch('/^\d{9}$/');
    expect($firstCode)->not->toBe($secondCode);
});

test('purchase assigns ID and Visa codes per item in a mixed order', function () {
    $customer = customer::create(['name' => 'Mixed Purchase Test', 'telp' => '08123456789']);
    $order = Order::create([
        'customer_id' => $customer->id,
        'order-UC' => 'mixed-purchase-test',
    ]);
    $idVisaProduct = product::create(['name' => 'ID Visa', 'type' => '111', 'price' => '0']);
    $printProduct = product::create(['name' => 'Standard print', 'type' => '101', 'price' => '0']);
    $idVisaItem = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $idVisaProduct->id,
        'printType' => '111',
        'printCount' => 1,
    ]);
    $printItem = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $printProduct->id,
        'printType' => '101',
        'printCount' => 1,
    ]);

    Http::preventStrayRequests();

    $generated = Livewire::new('purchase.⚡create')->puppet($order->id);

    expect($generated)->toBeTrue();
    expect(Http::recorded())->toHaveCount(0);

    $this->assertDatabaseHas('order_items', ['id' => $idVisaItem->id, 'code' => '000000000']);
    expect($printItem->fresh()->code)->toMatch('/^\d{9}$/');
    expect($printItem->fresh()->code)->not->toBe('000000000');
});

test('purchase does not succeed when a selected product has no generated code', function () {
    $customer = customer::create(['name' => 'Incomplete Purchase Test', 'telp' => '08123456789']);
    $order = Order::create([
        'customer_id' => $customer->id,
        'order-UC' => 'incomplete-purchase-test',
    ]);
    $firstProduct = product::create(['name' => 'First print', 'type' => '101', 'price' => '0']);
    $secondProduct = product::create(['name' => 'Second print', 'type' => '103', 'price' => '0']);
    $firstItem = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $firstProduct->id,
        'printType' => '101',
        'printCount' => 1,
    ]);
    $secondItem = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $secondProduct->id,
        'printType' => '103',
        'printCount' => 1,
    ]);

    // Kode kedua gagal dibuat: tidak ada satu pun kode yang boleh tersimpan.
    $generator = Mockery::mock(TransactionCodeGenerator::class);
    $generator->shouldReceive('generate')->once()->andReturn('111222333');
    $generator->shouldReceive('generate')->once()->andReturn(null);
    app()->instance(TransactionCodeGenerator::class, $generator);

    $generated = Livewire::new('purchase.⚡create')->puppet($order->id);

    expect($generated)->toBeFalse();
    $this->assertDatabaseHas('order_items', ['id' => $firstItem->id, 'code' => null]);
    $this->assertDatabaseHas('order_items', ['id' => $secondItem->id, 'code' => null]);
});
