<?php

use App\Models\CodeBatch;
use App\Models\customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\CgvCodeStock;
use App\Services\TransactionCodeGenerator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    foreach (['printType' => 'string', 'printCount' => 'unsignedInteger'] as $column => $type) {
        if (! Schema::hasColumn('order_items', $column)) {
            Schema::table('order_items', fn (Blueprint $table) => $table->{$type}($column)->nullable());
        }
    }
    foreach (['outlet' => 'string', 'total' => 'decimal'] as $column => $type) {
        if (! Schema::hasColumn('orders', $column)) {
            Schema::table('orders', fn (Blueprint $table) => $table->{$type}($column)->nullable());
        }
    }
    config(['services.booth.key' => 'test-key']);
    Product::create(['id' => 1, 'name' => 'Standar 2 Lembar', 'type' => '101', 'price' => '50000']);
    Product::create(['id' => 4, 'name' => 'High Angle', 'type' => '104', 'price' => '60000']);
    Product::create(['id' => 9, 'name' => 'Extra Print', 'type' => 'addon', 'price' => '10000']);
    $this->boss = User::factory()->create(['outlet' => 'superadmin']);
});

function makeBatch(array $over = []): CodeBatch
{
    test()->actingAs(test()->boss)->post(route('code-batches.store'), $over + [
        'kind' => 'cgv', 'name' => 'CGV Grand Indonesia', 'note' => 'Januari', 'product_id' => 4,
        'own_layout' => '1', 'print_count' => 1, 'quantity' => 50,
    ])->assertRedirect(route('code-batches.index'));

    return CodeBatch::latest('id')->firstOrFail();
}

test('only superadmin opens bulk codes', function (string $role) {
    $this->actingAs(User::factory()->create(['outlet' => $role]));

    $this->get(route('code-batches.index'))->assertRedirect(route('dashboard'));
    $this->post(route('code-batches.store'), [])->assertForbidden();
})->with(['admin', 'marketing', User::OUTLET_HRD, User::OUTLET_KEY_GENERATOR]);

test('superadmin sees the page and the sidebar link', function () {
    $this->actingAs($this->boss)->get(route('code-batches.index'))
        ->assertOk()
        ->assertSee('Bikin kode massal')
        ->assertSee('href="'.route('code-batches.index').'"', false);
    $this->actingAs(User::factory()->create(['outlet' => 'admin']))->get(route('dashboard'))
        ->assertDontSee('Bulk Kode');
});

test('a CGV batch makes one manual order per code, owned by the site', function () {
    $batch = makeBatch();

    expect($batch->only(['kind', 'name', 'note', 'product_id', 'print_type', 'print_count', 'quantity']))->toBe([
        'kind' => 'cgv', 'name' => 'CGV Grand Indonesia', 'note' => 'Januari', 'product_id' => 4,
        'print_type' => null, 'print_count' => 1, 'quantity' => 50,
    ]);

    $orders = Order::where('code_batch_id', $batch->id)->get();
    expect($orders)->toHaveCount(50)
        ->and($orders->pluck('status')->unique()->all())->toBe(['manual'])
        ->and($orders->every(fn ($o) => str_starts_with($o->{'order-UC'}, 'site-cgv-grand-indonesia-')))->toBeTrue()
        ->and(customer::find($orders->first()->customer_id)->name)->toBe('CGV Grand Indonesia');

    $codes = OrderItem::whereIn('order_id', $orders->pluck('id'))->pluck('code');
    expect($codes->unique())->toHaveCount(50)
        ->and($codes->every(fn ($c) => preg_match('/^[1-9]\d{8}$/', $c) === 1))->toBeTrue();
    expect(OrderItem::whereIn('order_id', $orders->pluck('id'))->whereNotNull('printType')->count())->toBe(0);
});

test('the fresh batch is offered for download right away', function () {
    $this->actingAs($this->boss)->post(route('code-batches.store'), [
        'kind' => 'cgv', 'name' => 'CGV Central Park', 'product_id' => 1, 'own_layout' => '1',
        'print_count' => 1, 'quantity' => 5,
    ])->assertSessionHas('fresh_batch');
    $batch = CodeBatch::firstOrFail();

    $this->followingRedirects()->get(route('code-batches.index'))->assertOk();
    $this->withSession(['fresh_batch' => $batch->id])->get(route('code-batches.index'))
        ->assertSee('5 kode CGV Central Park siap')
        ->assertSee(route('code-batches.export', $batch));
});

test('CGV batch codes show in the CGV codes box and work at the booth', function () {
    $batch = makeBatch(['quantity' => 30]);
    $code = OrderItem::whereIn('order_id', Order::where('code_batch_id', $batch->id)->pluck('id'))->value('code');

    $site = collect(app(CgvCodeStock::class)->sites())->firstWhere('site', 'CGV Grand Indonesia');
    expect($site['left'])->toBe(30);

    $this->withHeader('X-Api-Key', 'test-key')->postJson('/booth/coupon', ['code' => $code])
        ->assertOk()
        ->assertJson(['valid' => true, 'print_type' => null, 'print_count' => 1, 'product_id' => 4]);
});

test('an event batch with the product layout is not a CGV code', function () {
    $batch = makeBatch(['kind' => 'event', 'name' => 'Wedding Dina & Raka', 'own_layout' => '0', 'print_count' => 2, 'quantity' => 10]);

    expect($batch->print_type)->toBe('104');
    $order = Order::where('code_batch_id', $batch->id)->first();
    expect($order->{'order-UC'})->toStartWith('event-wedding-dina-raka-')
        ->and(OrderItem::where('order_id', $order->id)->value('printType'))->toBe('104')
        ->and(app(CgvCodeStock::class)->sites())->toBe([]);
});

test('a site that already got codes keeps one owner; a real guest with that name is left alone', function () {
    $guest = customer::create(['name' => 'CGV Grand Indonesia', 'telp' => '08123456789']);
    $first = makeBatch(['quantity' => 3]);
    $second = makeBatch(['quantity' => 3]);

    $owners = Order::whereIn('code_batch_id', [$first->id, $second->id])->pluck('customer_id')->unique();
    expect($owners)->toHaveCount(1)->and($owners->first())->not->toBe($guest->id);
});

test('the export lists every code with its status', function () {
    $batch = makeBatch(['quantity' => 4]);
    $items = OrderItem::whereIn('order_id', Order::where('code_batch_id', $batch->id)->pluck('id'))->orderBy('id')->get();
    DB::table('order_items')->where('id', $items[0]->id)->update(['used_at' => '2026-12-31 10:00:00']);

    $csv = $this->actingAs($this->boss)->get(route('code-batches.export', $batch))
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8')
        ->streamedContent();

    expect($csv)->toStartWith("\xEF\xBB\xBF".'No;Kode;CGV;Produk;Layout')
        ->toContain($items[0]->code.';"CGV Grand Indonesia";"High Angle";"pilih sendiri di booth";1;"Sudah dipakai";"2026-12-31 10:00:00"')
        ->toContain($items[3]->code.';"CGV Grand Indonesia"')
        ->and(substr_count($csv, 'Belum dipakai'))->toBe(3);
});

test('deleting a batch removes only the codes nobody used', function () {
    $batch = makeBatch(['quantity' => 10]);
    $ids = Order::where('code_batch_id', $batch->id)->orderBy('id')->pluck('id');
    DB::table('order_items')->whereIn('order_id', $ids->take(3))->update(['used_at' => now()]);

    $this->actingAs($this->boss)->delete(route('code-batches.destroy', $batch))
        ->assertRedirect(route('code-batches.index'))
        ->assertSessionHas('status', '7 kode CGV Grand Indonesia yang belum dipakai sudah dihapus. 3 kode yang sudah dipakai tetap disimpan.');

    expect(Order::where('code_batch_id', $batch->id)->count())->toBe(3)
        ->and(OrderItem::whereIn('order_id', $ids)->count())->toBe(3)
        ->and($batch->refresh()->deleted_count)->toBe(7);
});

test('a batch with no used codes is gone after deleting', function () {
    $batch = makeBatch(['quantity' => 5]);

    $this->actingAs($this->boss)->delete(route('code-batches.destroy', $batch));

    expect(CodeBatch::find($batch->id))->toBeNull()
        ->and(Order::where('code_batch_id', $batch->id)->count())->toBe(0);
});

test('too many codes and add-on products are refused', function () {
    $this->actingAs($this->boss)->post(route('code-batches.store'), [
        'kind' => 'cgv', 'name' => 'X', 'product_id' => 9, 'own_layout' => '1', 'print_count' => 1, 'quantity' => 5001,
    ])->assertSessionHasErrors(['product_id', 'quantity']);
    expect(CodeBatch::count())->toBe(0);
});

test('bulk codes never repeat an existing code and never start with 0', function () {
    $codes = app(TransactionCodeGenerator::class)->generateBulk(3000);

    expect($codes)->toHaveCount(3000)
        ->and(array_unique($codes))->toHaveCount(3000)
        ->and(collect($codes)->every(fn ($c) => is_string($c) && preg_match('/^[1-9]\d{8}$/', $c) === 1))->toBeTrue();
});
