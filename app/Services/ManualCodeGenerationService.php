<?php

namespace App\Services;

use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ManualCodeGenerationService
{
    private const MANUAL_ORDER_STATUS = 'manual';

    private const MANUAL_CUSTOMER_PHONE = '-manual-code-';

    public function __construct(private TransactionCodeGenerator $codeGenerator) {}

    /**
     * @return array<int, string>
     */
    public function eligiblePrintTypes(): array
    {
        return Product::query()
            ->whereNot('type', 'addon')
            ->where('type', '!=', '111')
            ->distinct()
            ->orderBy('type')
            ->pluck('type')
            ->map(fn ($type): string => (string) $type)
            ->values()
            ->all();
    }

    public function productForPrintType(string $printType): ?Product
    {
        return Product::query()
            ->whereNot('type', 'addon')
            ->where('type', '!=', '111')
            ->where('type', $printType)
            ->first();
    }

    public function generate(User $user, Product $product, int $printCount): ?string
    {
        $code = $this->codeGenerator->generate();

        if ($code === null) {
            return null;
        }

        DB::transaction(function () use ($user, $product, $printCount, $code): void {
            $orderId = DB::table('orders')->insertGetId([
                'customer_id' => $this->manualCodeCustomerId(),
                'status' => self::MANUAL_ORDER_STATUS,
                'order-UC' => 'manual-'.now()->format('YmdHis').'-'.$code,
                'outlet' => $user->outlet,
                'total' => '0',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('order_items')->insert([
                'order_id' => $orderId,
                'product_id' => $product->id,
                'printType' => (string) $product->type,
                'printCount' => $printCount,
                'code' => $code,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return $code;
    }

    private function manualCodeCustomerId(): int
    {
        $existing = DB::table('customers')->where('telp', self::MANUAL_CUSTOMER_PHONE)->value('id');

        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('customers')->insertGetId([
            'name' => 'Manual Code',
            'telp' => self::MANUAL_CUSTOMER_PHONE,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
