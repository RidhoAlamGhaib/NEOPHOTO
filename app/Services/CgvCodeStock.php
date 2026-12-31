<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Codes CGV sells at its sites (orders imported with order-UC "site-<site>-<code>", the
 * customer is the site): per site and product how many are left, how fast they go and
 * whether new codes must be sent.
 */
class CgvCodeStock
{
    /** Left at or below this (or gone within URGENT_DAYS): urgent, send now. */
    public const URGENT_LEFT = 20;

    public const URGENT_DAYS = 3;

    /** Left at or below this (or gone within LOW_DAYS): send soon. */
    public const LOW_LEFT = 50;

    public const LOW_DAYS = 7;

    private const ORDER_PREFIX = 'site-%';

    /** @var array<string, int> */
    private const SEVERITY = ['empty' => 0, 'urgent' => 1, 'low' => 2, 'ok' => 3];

    /**
     * One entry per site, most urgent first.
     *
     * @return array<int, array{site: string, level: string, left: int, products: array<int, array{product: string, total: int, used: int, left: int, used_7d: int, days_left: ?int, last_used: ?string, level: string}>}>
     */
    public function sites(): array
    {
        $hasUsed = Schema::hasColumn('order_items', 'used_at');
        $since = Carbon::now()->subDays(7)->format('Y-m-d H:i:s');

        $rows = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('customers', 'customers.id', '=', 'orders.customer_id')
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->where('orders.order-UC', 'like', self::ORDER_PREFIX)
            ->groupBy('customers.name', 'order_items.product_id', 'products.name')
            ->select('customers.name as site', 'order_items.product_id', 'products.name as product')
            ->selectRaw('COUNT(*) as total')
            ->when($hasUsed, fn ($q) => $q
                ->selectRaw('SUM(CASE WHEN order_items.used_at IS NOT NULL THEN 1 ELSE 0 END) as used')
                ->selectRaw('SUM(CASE WHEN order_items.used_at >= ? THEN 1 ELSE 0 END) as used_7d', [$since])
                ->selectRaw('MAX(order_items.used_at) as last_used'))
            ->when(! $hasUsed, fn ($q) => $q->selectRaw('0 as used, 0 as used_7d, NULL as last_used'))
            ->get();

        $sites = [];
        foreach ($rows as $row) {
            $left = max(0, (int) $row->total - (int) $row->used);
            $perDay = (int) $row->used_7d / 7;
            $daysLeft = $perDay > 0 ? (int) floor($left / $perDay) : null;
            $sites[$row->site]['products'][] = [
                'product' => (string) ($row->product ?? ('Produk #'.$row->product_id)),
                'total' => (int) $row->total,
                'used' => (int) $row->used,
                'left' => $left,
                'used_7d' => (int) $row->used_7d,
                'days_left' => $daysLeft,
                'last_used' => $row->last_used
                    ? Carbon::parse($row->last_used)->timezone(config('app.timezone'))->format('d M H:i') : null,
                'level' => $this->level($left, $daysLeft),
            ];
        }

        $out = [];
        foreach ($sites as $site => $data) {
            $products = $data['products'];
            usort($products, fn (array $a, array $b): int => self::SEVERITY[$a['level']] <=> self::SEVERITY[$b['level']]
                ?: $a['left'] <=> $b['left']);
            $out[] = [
                'site' => (string) $site,
                'level' => $products[0]['level'],
                'left' => array_sum(array_column($products, 'left')),
                'products' => $products,
            ];
        }
        usort($out, fn (array $a, array $b): int => self::SEVERITY[$a['level']] <=> self::SEVERITY[$b['level']]
            ?: $a['products'][0]['left'] <=> $b['products'][0]['left']
            ?: strnatcasecmp($a['site'], $b['site']));

        return $out;
    }

    /**
     * Text to paste in a chat: the sites that need codes, one line per product.
     *
     * @param  array<int, array<string, mixed>>  $sites
     */
    public function message(array $sites): string
    {
        $label = ['empty' => 'HABIS', 'urgent' => 'URGENT', 'low' => 'Perlu kirim'];
        $lines = [];
        foreach ($sites as $site) {
            foreach ($site['products'] as $p) {
                if (! isset($label[$p['level']])) {
                    continue;
                }
                $eta = match (true) {
                    $p['days_left'] === null, $p['left'] <= 0 => '',
                    $p['days_left'] === 0 => ' (habis hari ini)',
                    default => ' (habis ±'.$p['days_left'].' hari lagi)',
                };
                $lines[] = "- {$site['site']}, {$p['product']}: sisa {$p['left']} kode{$eta} [{$label[$p['level']]}]";
            }
        }
        if ($lines === []) {
            return '';
        }

        return 'Sisa kode CGV per '.Carbon::now()->timezone(config('app.timezone'))->format('d M Y H:i')
            ." (mohon dikirim kode baru):\n".implode("\n", $lines);
    }

    private function level(int $left, ?int $daysLeft): string
    {
        return match (true) {
            $left <= 0 => 'empty',
            $left <= self::URGENT_LEFT || ($daysLeft !== null && $daysLeft <= self::URGENT_DAYS) => 'urgent',
            $left <= self::LOW_LEFT || ($daysLeft !== null && $daysLeft <= self::LOW_DAYS) => 'low',
            default => 'ok',
        };
    }
}
