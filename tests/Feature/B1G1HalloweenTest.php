<?php

use App\Models\product;
use App\Models\User;
use App\Services\StoreCartDraft;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function () {
    Schema::table('products', function (Blueprint $table): void {
        $table->string('status')->default('active');
    });

    Schema::table('order_items', function (Blueprint $table): void {
        $table->string('printType')->nullable();
        $table->unsignedInteger('printCount')->nullable();
    });

    product::create(['id' => 1, 'name' => 'Standar 2 Lembar', 'type' => '101', 'price' => '50000']);
    product::create(['id' => 2, 'name' => 'Standar 4 Foto', 'type' => '103', 'price' => '45000']);
    product::create(['id' => 3, 'name' => 'Standar 6 Foto', 'type' => '105', 'price' => '45000']);
    product::create(['id' => 4, 'name' => 'High Angle', 'type' => '104', 'price' => '60000']);
    product::create(['id' => 14, 'name' => 'B1G1 HALLOWEEN', 'type' => '106', 'price' => '60000']);

});

test('b1g1 adds a paid high angle line plus the free product picked in the dropdown', function () {
    $cart = Livewire::test('cart.⚡cart-create')
        ->set('b1g1FreeProductId', 3)
        ->call('toggleProduct', 14)
        ->assertDontSee('wire:model.live="b1g1FreeProductId"', false)
        ->assertSee('Standar 6 Foto ×1');

    $lines = collect(app(StoreCartDraft::class)->get($cart->instance()->id)['items'])
        ->where('product_id', 14);

    expect($lines)->toHaveCount(2);
    expect($lines->pluck('printType')->all())->toBe([104, 105]);
    expect($lines->pluck('printCount')->all())->toBe([1, 1]);
});

test('b1g1 keeps its selected free product when adding another unit', function () {
    $cart = Livewire::test('cart.⚡cart-create')
        ->set('b1g1FreeProductId', 3)
        ->call('toggleProduct', 14)
        ->set('b1g1FreeProductId', 1)
        ->call('increaseProduct', 14);

    $lines = collect(app(StoreCartDraft::class)->get($cart->instance()->id)['items']);

    expect($lines->where('printType', 105))->toHaveCount(2);
    expect($lines->where('printType', 101))->toHaveCount(0);
});

test('b1g1 free standar 2 lembar prints a single sheet like any other product', function () {
    $cart = Livewire::test('cart.⚡cart-create')
        ->set('b1g1FreeProductId', 1)
        ->call('toggleProduct', 14);

    $items = app(StoreCartDraft::class)->get($cart->instance()->id)['items'];

    expect(collect($items)->firstWhere('printType', 101)['printCount'])->toBe(1);
});

test('b1g1 rejects a free product outside standar 1-3 and falls back to standar 2 lembar', function () {
    $cart = Livewire::test('cart.⚡cart-create')
        ->set('b1g1FreeProductId', 4)
        ->call('toggleProduct', 14);

    $items = collect(app(StoreCartDraft::class)->get($cart->instance()->id)['items']);

    expect($items->firstWhere('printType', 101)['printCount'])->toBe(1);
    expect($items->firstWhere('printType', 104)['printCount'])->toBe(1);
});

test('b1g1 decrease removes the whole pair', function () {
    $cart = Livewire::test('cart.⚡cart-create')
        ->set('b1g1FreeProductId', 2)
        ->call('toggleProduct', 14)
        ->call('increaseProduct', 14)
        ->call('decreaseProduct', 14);

    $items = collect(app(StoreCartDraft::class)->get($cart->instance()->id)['items']);

    expect($items->where('product_id', 14))->toHaveCount(2);
});

test('checkout charges 60k once per b1g1 unit and labels the free product', function () {
    $cart = Livewire::test('cart.⚡cart-create')
        ->set('b1g1FreeProductId', 2)
        ->call('toggleProduct', 14);

    $this->actingAs(User::factory()->create(['outlet' => 'Neo Soho']));

    $checkout = Livewire::test('purchase.⚡create', ['id' => $cart->instance()->id]);

    expect((float) $checkout->instance()->total)->toBe(60000.0);
    $checkout->assertSee('(Gratis: Standar 4 Foto)')
        ->assertSee('GRATIS');
});
