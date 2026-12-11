<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemAddon;
use App\Models\Product;
use Illuminate\Support\Str;

class StoreCartDraft
{
    private const SESSION_KEY = 'store_cart_drafts';

    public function create(): string
    {
        $id = (string) Str::uuid();

        session()->put($this->sessionKey($id), [
            'next_item_id' => 1,
            'items' => [],
        ]);

        return $id;
    }

    public function exists(string $id): bool
    {
        return is_array(session()->get($this->sessionKey($id)));
    }

    /**
     * @return array{next_item_id: int, items: array<int, array<string, mixed>>}
     */
    public function get(string $id): array
    {
        $cart = session()->get($this->sessionKey($id));

        abort_unless(is_array($cart), 404);

        return $cart;
    }

    /**
     * @param  array{next_item_id: int, items: array<int, array<string, mixed>>}  $cart
     */
    public function save(string $id, array $cart): void
    {
        abort_unless($this->exists($id), 404);

        session()->put($this->sessionKey($id), $cart);
    }

    public function addItem(string $id, int $productId, string|int $printType, int $printCount): void
    {
        $cart = $this->get($id);
        $itemId = $cart['next_item_id'];
        $cart['next_item_id']++;
        $cart['items'][$itemId] = [
            'id' => $itemId,
            'product_id' => $productId,
            'printType' => $printType,
            'printCount' => $printCount,
            'addons' => [],
        ];

        $this->save($id, $cart);
    }

    public function order(string $id): Order
    {
        $cart = $this->get($id);
        $items = $cart['items'];
        $productIds = collect($items)
            ->pluck('product_id')
            ->merge(collect($items)->flatMap(fn (array $item): array => array_keys($item['addons'])))
            ->unique()
            ->values();
        $products = Product::query()->whereIn('id', $productIds)->get()->keyBy('id');

        $orderItems = collect($items)->map(function (array $attributes) use ($products): OrderItem {
            $item = new OrderItem([
                'product_id' => $attributes['product_id'],
                'printType' => $attributes['printType'],
                'printCount' => $attributes['printCount'],
            ]);
            $item->id = $attributes['id'];
            $item->setRelation('product', $products->get($attributes['product_id']) ?? Product::findOrFail($attributes['product_id']));

            $addons = collect($attributes['addons'])->map(function (int $quantity, int|string $addonId) use ($item, $products): OrderItemAddon {
                $addon = new OrderItemAddon([
                    'order_item_id' => $item->id,
                    'addon_id' => $addonId,
                    'qty' => $quantity,
                ]);
                $addon->setRelation('addon', $products->get($addonId) ?? Product::findOrFail($addonId));

                return $addon;
            });

            $item->setRelation('addons', $addons);

            return $item;
        });

        $order = new Order([
            'status' => 'pending',
        ]);
        $order->id = $id;
        $order->setRelation('items', $orderItems);

        return $order;
    }

    public function persist(string $id, int $customerId): Order
    {
        $cart = $this->get($id);

        abort_if($cart['items'] === [], 422, 'Cannot complete an empty order.');

        $order = Order::create([
            'customer_id' => $customerId,
            'status' => 'pending',
            'order-UC' => 'ORD-'.Str::upper(Str::random(13)),
        ]);

        foreach ($cart['items'] as $attributes) {
            $item = OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $attributes['product_id'],
                'printType' => $attributes['printType'],
                'printCount' => $attributes['printCount'],
            ]);

            foreach ($attributes['addons'] as $addonId => $quantity) {
                OrderItemAddon::create([
                    'order_item_id' => $item->id,
                    'addon_id' => $addonId,
                    'qty' => $quantity,
                ]);
            }
        }

        return $order;
    }

    public function updateAddon(string $id, int $itemId, int $addonId, int $change): void
    {
        $cart = $this->get($id);

        abort_unless(isset($cart['items'][$itemId]), 404);
        abort_unless(in_array($change, [-1, 1], true), 422);

        $item = &$cart['items'][$itemId];
        $previousQuantity = (int) ($item['addons'][$addonId] ?? 0);

        if ($change < 0 && $previousQuantity === 0) {
            return;
        }

        $quantity = $previousQuantity + $change;

        if ($quantity === 0) {
            unset($item['addons'][$addonId]);
        } else {
            $item['addons'][$addonId] = $quantity;
        }

        if (in_array($addonId, [6, 7], true)) {
            $item['printCount'] = max(0, (int) $item['printCount'] + $change);
        }

        $this->save($id, $cart);
    }

    public function forget(string $id): void
    {
        session()->forget($this->sessionKey($id));
    }

    private function sessionKey(string $id): string
    {
        return self::SESSION_KEY.'.'.$id;
    }
}
