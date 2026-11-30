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

    product::create(['id' => 1, 'name' => 'Standar 2 Lembar', 'type' => '101', 'price' => '50000']);
    product::create(['id' => 4, 'name' => 'High Angle', 'type' => '104', 'price' => '60000']);

    $customer = customer::create(['name' => 'Code Test', 'telp' => '08123456789']);

    $this->order = Order::create([
        'customer_id' => $customer->id,
        'order-UC' => 'code-test',
    ]);

    $this->actingAs(User::factory()->create(['outlet' => 'Neo Soho']));
});

test('puppet generates a nine digit code for every order item', function () {
    OrderItem::create(['order_id' => $this->order->id, 'product_id' => 1, 'printType' => '101', 'printCount' => 1]);
    OrderItem::create(['order_id' => $this->order->id, 'product_id' => 4, 'printType' => '104', 'printCount' => 1]);

    $component = Livewire::test('purchase.⚡create', ['id' => $this->order->id]);

    expect($component->instance()->puppet($this->order->id))->toBeTrue();

    $codes = OrderItem::where('order_id', $this->order->id)->pluck('code');

    expect($codes)->toHaveCount(2);

    foreach ($codes as $code) {
        expect($code)->toMatch('/^\d{9}$/');
    }
});

test('puppet never reissues a code already stored in the database', function () {
    OrderItem::create([
        'order_id' => $this->order->id,
        'product_id' => 1,
        'printType' => '101',
        'printCount' => 1,
        'code' => '123456789',
    ]);

    OrderItem::create(['order_id' => $this->order->id, 'product_id' => 4, 'printType' => '104', 'printCount' => 1]);

    Livewire::test('purchase.⚡create', ['id' => $this->order->id])
        ->instance()
        ->puppet($this->order->id);

    $codes = OrderItem::where('order_id', $this->order->id)->pluck('code');

    expect($codes->unique())->toHaveCount($codes->count());
});

test('puppet keeps the free sentinel code for print type 111', function () {
    OrderItem::create(['order_id' => $this->order->id, 'product_id' => 1, 'printType' => '111', 'printCount' => 1]);
    OrderItem::create(['order_id' => $this->order->id, 'product_id' => 4, 'printType' => '104', 'printCount' => 1]);

    Livewire::test('purchase.⚡create', ['id' => $this->order->id])
        ->instance()
        ->puppet($this->order->id);

    expect(OrderItem::where('printType', '111')->value('code'))->toBe('000000000');
    expect(OrderItem::where('printType', '104')->value('code'))->not->toBe('000000000');
});

test('puppet issues distinct codes across items in the same order', function () {
    foreach (range(1, 12) as $ignored) {
        OrderItem::create(['order_id' => $this->order->id, 'product_id' => 4, 'printType' => '104', 'printCount' => 1]);
    }

    Livewire::test('purchase.⚡create', ['id' => $this->order->id])
        ->instance()
        ->puppet($this->order->id);

    $codes = OrderItem::where('order_id', $this->order->id)->pluck('code');

    expect($codes)->toHaveCount(12);
    expect($codes->unique())->toHaveCount(12);
});

test('puppet makes no outbound http request', function () {
    Illuminate\Support\Facades\Http::preventStrayRequests();

    OrderItem::create(['order_id' => $this->order->id, 'product_id' => 4, 'printType' => '104', 'printCount' => 1]);

    Livewire::test('purchase.⚡create', ['id' => $this->order->id])
        ->instance()
        ->puppet($this->order->id);

    expect(OrderItem::where('order_id', $this->order->id)->value('code'))->toMatch('/^\d{9}$/');
});
