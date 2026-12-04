<?php

use App\Models\customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\product;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    Schema::table('order_items', function (Blueprint $table): void {
        $table->string('printType')->nullable();
        $table->unsignedInteger('printCount')->nullable();
    });

    config(['services.booth.key' => 'test-key']);

    product::create(['id' => 4, 'name' => 'High Angle', 'type' => '104', 'price' => '60000']);
    product::create(['id' => 11, 'name' => 'BIGROOM 4 Photos', 'type' => '103', 'price' => '120000']);

    $customer = customer::create(['name' => 'Usage Test', 'telp' => '08123450000']);
    $this->order = Order::create(['customer_id' => $customer->id, 'status' => 'paid', 'order-UC' => 'usage-test']);
});

function boothItem(int $orderId, int $productId, string $code, int $printCount = 1): OrderItem
{
    return OrderItem::create([
        'order_id' => $orderId,
        'product_id' => $productId,
        'printType' => (string) (100 + $productId),
        'printCount' => $printCount,
        'code' => $code,
    ]);
}

test('a bigroom code prints two sheets even when the order says one', function () {
    boothItem($this->order->id, 11, '111111111', 1);
    boothItem($this->order->id, 4, '444444444', 1);

    $this->withHeader('X-Api-Key', 'test-key')
        ->postJson('/booth/coupon', ['code' => '111111111'])
        ->assertOk()
        ->assertJson(['valid' => true, 'print_count' => 2]);

    $this->withHeader('X-Api-Key', 'test-key')
        ->postJson('/booth/coupon', ['code' => '444444444'])
        ->assertOk()
        ->assertJson(['valid' => true, 'print_count' => 1]);
});

test('a bigroom order with more sheets keeps its own count', function () {
    boothItem($this->order->id, 11, '111111112', 4);

    $this->withHeader('X-Api-Key', 'test-key')
        ->postJson('/booth/coupon', ['code' => '111111112'])
        ->assertJson(['print_count' => 4]);
});

test('using a code stores the machine and the outlet separately', function () {
    $item = boothItem($this->order->id, 4, '444444445');

    $this->withHeader('X-Api-Key', 'test-key')
        ->postJson('/booth/coupon/use', [
            'code' => '444444445', 'item_id' => $item->id, 'machine' => 'Booth 2', 'outlet' => 'Neo Soho',
        ])
        ->assertOk()
        ->assertJson(['valid' => true]);

    $row = DB::table('order_items')->find($item->id);
    expect($row->used_machine)->toBe('Booth 2')
        ->and($row->used_outlet)->toBe('Neo Soho')
        ->and($row->used_at)->not->toBeNull();
});

test('the end of a session stores layout, frame and counts', function () {
    $item = boothItem($this->order->id, 11, '111111113');

    $this->withHeader('X-Api-Key', 'test-key')
        ->postJson('/booth/coupon/done', [
            'code' => '111111113', 'item_id' => $item->id, 'machine' => 'Booth 1', 'outlet' => 'Neo Soho',
            'layout' => 'BIGROOM 4 Photos', 'frame' => 'christmas/2', 'photos' => 18, 'prints' => 2,
            'folder_url' => 'https://drive.google.com/drive/folders/abc',
        ])
        ->assertOk()
        ->assertJson(['ok' => true, 'saved' => true, 'item_id' => $item->id]);

    $row = DB::table('order_items')->find($item->id);
    expect($row->used_layout)->toBe('BIGROOM 4 Photos')
        ->and($row->used_frame)->toBe('christmas/2')
        ->and((int) $row->used_photos)->toBe(18)
        ->and((int) $row->used_prints)->toBe(2)
        ->and($row->used_machine)->toBe('Booth 1')
        ->and($row->used_outlet)->toBe('Neo Soho')
        ->and($row->used_at)->not->toBeNull()
        ->and($row->used_done_at)->not->toBeNull();
});

test('the end of a session needs the booth key and a known code', function () {
    $this->postJson('/booth/coupon/done', ['code' => '000000001'])->assertUnauthorized();

    $this->withHeader('X-Api-Key', 'test-key')
        ->postJson('/booth/coupon/done', ['code' => '000000001'])
        ->assertNotFound();
});

test('the dashboard exports code usage as csv', function () {
    $item = boothItem($this->order->id, 11, '111111114');
    DB::table('order_items')->where('id', $item->id)->update([
        'used_at' => now('Asia/Jakarta')->format('Y-m-d H:i:s'),
        'used_machine' => 'Booth 1', 'used_outlet' => 'Neo Soho',
        'used_frame' => 'christmas/2', 'used_photos' => 18, 'used_prints' => 2,
    ]);
    boothItem($this->order->id, 4, '444444446');   // never used: not in the export

    $this->actingAs(User::factory()->create(['outlet' => 'admin']));

    $csv = $this->get('/dashboard/export-code-usage?period=all')
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8')
        ->streamedContent();

    expect($csv)->toContain('Frame dipilih')
        ->toContain('111111114')
        ->toContain('christmas/2')
        ->toContain('Neo Soho')
        ->toContain('BIGROOM 4 Photos')
        ->not->toContain('444444446');

    expect($this->get('/dashboard/export-code-usage?period=all&outlet=Kemang')->streamedContent())
        ->not->toContain('111111114');
});

test('outlet staff cannot export code usage', function () {
    $this->actingAs(User::factory()->create(['outlet' => 'Neo Soho']));

    $this->get('/dashboard/export-code-usage')->assertRedirect('/login');
});
