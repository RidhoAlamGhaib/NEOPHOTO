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

    /**
     * The product an empty print type is stored under (order_items.product_id may not be
     * empty): the standard one, the lowest eligible type. The guest still picks the layout.
     */
    public function productForEmptyPrintType(): ?Product
    {
        $type = $this->eligiblePrintTypes()[0] ?? null;

        return $type === null ? null : $this->productForPrintType($type);
    }

    /**
     * @param  bool  $emptyPrintType  no printType: the guest picks the layout at the booth
     */
    public function generate(User $user, Product $product, int $printCount, bool $emptyPrintType = false): ?string
    {
        $code = $this->codeGenerator->generate();

        if ($code === null) {
            return null;
        }

        DB::transaction(function () use ($user, $product, $printCount, $code, $emptyPrintType): void {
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
                'printType' => $emptyPrintType ? null : (string) $product->type,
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
