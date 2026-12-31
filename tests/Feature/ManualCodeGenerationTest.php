<?php

use App\Models\customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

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

    Product::create(['id' => 4, 'name' => 'High Angle', 'type' => '104', 'price' => '60000']);

    $this->actingAs(User::factory()->create(['outlet' => 'admin']));
});

test('manual generation stores a nine digit code on a manual order', function () {
    $response = $this->post(route('dashboard.key-generator.store'), [
        'print_type' => '104',
        'print_count' => 2,
    ]);

    $response->assertRedirect(route('dashboard'))
        ->assertSessionHas('generatedCode');
    $item = OrderItem::firstOrFail();

    expect($item->code)->toMatch('/^\d{9}$/');
    expect((int) $item->printCount)->toBe(2);
    expect($item->printType)->toBe('104');

    expect(Order::firstOrFail()->status)->toBe('manual');
});

test('manual generation returns the code as json for dashboard async requests', function () {
    $response = $this->postJson(route('dashboard.key-generator.store'), [
        'print_type' => '104',
        'print_count' => 2,
    ]);

    $response->assertOk()
        ->assertJsonPath('code', OrderItem::firstOrFail()->code);
});

test('async manual generation returns validation errors without creating orders', function () {
    $this->postJson(route('dashboard.key-generator.store'), [
        'print_type' => '104',
        'print_count' => 0,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['print_count']);

    expect(Order::count())->toBe(0);
});

test('key generator accounts can create manual codes from their isolated section', function () {
    $this->actingAs(User::factory()->create(['outlet' => User::OUTLET_KEY_GENERATOR]));

    $this->post(route('dashboard.key-generator.store'), [
        'print_type' => '104',
        'print_count' => 2,
    ])->assertRedirect(route('dashboard'))
        ->assertSessionHas('generatedCode');

    $order = Order::firstOrFail();
    $item = OrderItem::firstOrFail();

    expect($order->status)->toBe('manual');
    expect($order->outlet)->toBe(User::OUTLET_KEY_GENERATOR);
    expect($item->printType)->toBe('104');
    expect((int) $item->printCount)->toBe(2);
});

test('manual orders stay out of the paid sales figures', function () {
    $this->post(route('dashboard.key-generator.store'), [
        'print_type' => '104',
        'print_count' => 1,
    ]);

    expect(Order::where('status', 'paid')->count())->toBe(0);
});

test('manual generation never reuses an existing code', function () {
    foreach (range(1, 8) as $ignored) {
        $this->post(route('dashboard.key-generator.store'), [
            'print_type' => '104',
            'print_count' => 1,
        ])->assertRedirect(route('dashboard'));
    }

    $codes = OrderItem::pluck('code');

    expect($codes)->toHaveCount(8);
    expect($codes->unique())->toHaveCount(8);
});

test('manual generation reuses one placeholder customer', function () {
    foreach (range(1, 2) as $ignored) {
        $this->post(route('dashboard.key-generator.store'), [
            'print_type' => '104',
            'print_count' => 1,
        ])->assertRedirect(route('dashboard'));
    }

    expect(Order::pluck('customer_id')->unique())->toHaveCount(1);
});

test('the booth accepts a manual code', function () {
    config(['services.booth.key' => 'test-key']);

    $this->post(route('dashboard.key-generator.store'), [
        'print_type' => '104',
        'print_count' => 3,
    ])->assertRedirect(route('dashboard'));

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

test('manual generation rejects invalid print types and counts without creating orders', function (array $input, string $field) {
    $this->from(route('dashboard'))
        ->post(route('dashboard.key-generator.store'), $input)
        ->assertInvalid([$field]);

    expect(Order::count())->toBe(0);
})->with([
    'ineligible print type' => [['print_type' => '111', 'print_count' => 1], 'print_type'],
    'zero print count' => [['print_type' => '104', 'print_count' => 0], 'print_count'],
    'count above the limit' => [['print_type' => '104', 'print_count' => 101], 'print_count'],
]);

test('an empty print type leaves the layout to the guest at the booth', function () {
    Product::create(['id' => 1, 'name' => 'Standar 2 Lembar', 'type' => '101', 'price' => '50000']);
    config(['services.booth.key' => 'test-key']);

    $this->postJson(route('dashboard.key-generator.store'), ['print_type' => '', 'print_count' => 2])
        ->assertOk()
        ->assertJson(['print_type' => null]);

    $item = OrderItem::sole();
    expect($item->printType)->toBeNull()
        ->and($item->product_id)->toBe(1)
        ->and((int) $item->printCount)->toBe(2);

    $this->withHeader('X-Api-Key', 'test-key')->postJson('/booth/coupon', ['code' => $item->code])
        ->assertOk()
        ->assertJson(['valid' => true, 'print_type' => null, 'print_count' => 2]);
});

test('the generator offers the empty print type first', function () {
    $this->get(route('dashboard'))
        ->assertSeeInOrder(['<option value=""', 'Kosong: customer pilih layout di booth', '<option value="104"'], false);
});
