<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\product;
use App\Models\User;
use App\Services\StoreCartDraft;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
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
    Schema::table('orders', function (Blueprint $table): void {
        $table->unsignedInteger('total')->nullable();
        $table->unsignedBigInteger('promo_id')->nullable();
        $table->string('outlet')->nullable();
    });

    product::create(['id' => 1, 'name' => 'Standar 2 Lembar', 'type' => '101', 'price' => '50000']);
    product::create(['id' => 2, 'name' => 'Standar 4 Foto', 'type' => '103', 'price' => '45000']);
    product::create(['id' => 3, 'name' => 'Standar 6 Foto', 'type' => '105', 'price' => '45000']);
    product::create(['id' => 4, 'name' => 'High Angle', 'type' => '104', 'price' => '60000']);
    product::create(['id' => 13, 'name' => 'ID / VISA', 'type' => '111', 'price' => '45000']);

    $this->btsProduct = product::where('type', '107')->firstOrFail();
});

test('BTS package generates one code for the selected product', function () {
    $cart = Livewire::test('cart.⚡cart-create')
        ->assertSee('Paket Khusus BTS')
        ->assertSee('Pilih produk untuk dibuatkan kode')
        ->assertSee('High Angle')
        ->assertSee('Rp 55.000')
        ->set('btsProductId', 3)
        ->call('toggleProduct', $this->btsProduct->id);

    $cart->assertHasNoErrors()
        ->assertDontSee('wire:model.live="btsProductId"', false)
        ->assertSee('Standar 6 Foto ×1')
        ->assertSee('Rp 50.000');

    $draftId = $cart->instance()->id;
    $draftItems = app(StoreCartDraft::class)->get($draftId)['items'];
    $item = reset($draftItems);

    expect(count($draftItems))->toBe(1);
    expect((int) $item['product_id'])->toBe((int) $this->btsProduct->id);
    expect((string) $item['printType'])->toBe('105');
    expect((int) $item['printCount'])->toBe(1);
    $this->assertDatabaseCount('orders', 0);
    $this->assertDatabaseCount('order_items', 0);

    // Kode dibuat di website sendiri, bukan dari generate server.
    Http::preventStrayRequests();

    $cashier = User::factory()->create(['outlet' => 'Neo Soho']);
    $this->actingAs($cashier);

    $checkout = Livewire::test('purchase.⚡create', ['id' => $draftId])
        ->assertSee('Paket Khusus BTS (Kode untuk: Standar 6 Foto)')
        ->assertSee('Rp 50.000');

    expect((float) $checkout->instance()->total)->toBe(50000.0);

    $checkout->set('name', 'BTS Test Customer')
        ->set('telp', '08123456789')
        ->set('email', 'bts@example.com')
        ->set('appr', 'APPR-123')
        ->call('addcustomer')
        ->assertHasNoErrors();

    $order = Order::firstOrFail();
    $persistedItem = OrderItem::where('order_id', $order->id)->firstOrFail();

    expect($persistedItem->code)->toMatch('/^\d{9}$/');
    expect(Http::recorded())->toHaveCount(0);
});

test('BTS package prints Standar 2 Lembar once, like any other product', function () {
    $cart = Livewire::test('cart.⚡cart-create')
        ->set('btsProductId', 1)
        ->call('toggleProduct', $this->btsProduct->id)
        ->assertHasNoErrors()
        ->assertSee('Rp 55.000');

    $items = app(StoreCartDraft::class)->get($cart->instance()->id)['items'];
    $item = reset($items);

    expect(count($items))->toBe(1);
    expect((int) $item['product_id'])->toBe((int) $this->btsProduct->id);
    expect((string) $item['printType'])->toBe('101');
    expect((int) $item['printCount'])->toBe(1);
    $this->assertDatabaseCount('order_items', 0);
});

test('BTS package adds 5000 to the High Angle price', function () {
    $cart = Livewire::test('cart.⚡cart-create')
        ->set('btsProductId', 4)
        ->assertSee('Rp 65.000')
        ->call('toggleProduct', $this->btsProduct->id)
        ->assertHasNoErrors()
        ->assertSee('Rp 65.000');

    $this->actingAs(User::factory()->create(['outlet' => 'Neo Soho']));

    expect((float) Livewire::test('purchase.⚡create', ['id' => $cart->instance()->id])->instance()->total)
        ->toBe(65000.0);
});

test('BTS package uses the ID/Visa no-code exception', function () {
    $cart = Livewire::test('cart.⚡cart-create')
        ->assertSee('ID / VISA')
        ->set('btsProductId', 13)
        ->call('toggleProduct', $this->btsProduct->id)
        ->assertHasNoErrors()
        ->assertSee('ID / VISA ×1');

    $draftId = $cart->instance()->id;
    $items = app(StoreCartDraft::class)->get($draftId)['items'];
    $item = reset($items);

    expect((int) $item['product_id'])->toBe((int) $this->btsProduct->id);
    expect((string) $item['printType'])->toBe('111');
    expect((int) $item['printCount'])->toBe(1);

    Http::preventStrayRequests();

    $this->actingAs(User::factory()->create(['outlet' => 'Neo Soho']));

    $checkout = Livewire::test('purchase.⚡create', ['id' => $draftId])
        ->assertSee('Paket Khusus BTS (Kode untuk: ID / VISA)')
        ->assertSee('Rp 50.000');

    expect((float) $checkout->instance()->total)->toBe(50000.0);
});

test('BTS package keeps its selected product when adding another unit', function () {
    $cart = Livewire::test('cart.⚡cart-create')
        ->set('btsProductId', 3)
        ->call('toggleProduct', $this->btsProduct->id)
        ->set('btsProductId', 2)
        ->call('increaseProduct', $this->btsProduct->id);

    $items = collect(app(StoreCartDraft::class)->get($cart->instance()->id)['items']);

    expect($items->where('printType', '105'))->toHaveCount(2);
    expect($items->where('printType', '103'))->toHaveCount(0);
});

test('BTS package rejects a product outside its selector choices', function () {
    $cart = Livewire::test('cart.⚡cart-create')
        ->set('btsProductId', 14)
        ->call('toggleProduct', $this->btsProduct->id)
        ->assertHasErrors('btsProductId');

    expect(app(StoreCartDraft::class)->get($cart->instance()->id)['items'])->toBe([]);
    $this->assertDatabaseCount('order_items', 0);
});
