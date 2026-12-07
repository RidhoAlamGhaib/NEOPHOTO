<?php

namespace App\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MarketingDashboardAnalytics
{
    private const B1G1_PRODUCT_ID = 14;

    private const B1G1_PAID_PRINT_TYPE = 104;

    /**
     * @return array<int, string>
     */
    public function outletOptions(): array
    {
        return User::query()
            ->whereNotNull('outlet')
            ->distinct()
            ->orderBy('outlet')
            ->pluck('outlet')
            ->reject(fn (string $outlet): bool => in_array(
                strtolower(trim($outlet)),
                ['admin', 'superadmin', 'marketing', 'hrd', 'all', 'all outlet'],
                true,
            ))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function getInsights(string $period, string $selectedOutlet): array
    {
        $now = Carbon::now();

        $range = match ($period) {
            'daily' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'weekly' => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
            'monthly' => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
            '3months' => [$now->copy()->subMonthsNoOverflow(3)->startOfDay(), $now->copy()->endOfDay()],
            '6months' => [$now->copy()->subMonthsNoOverflow(6)->startOfDay(), $now->copy()->endOfDay()],
            default => null,
        };
        $periodLabel = match ($period) {
            'daily' => 'Today',
            'weekly' => 'Last 7 days',
            'monthly' => 'Last 30 days',
            '3months' => 'Past 3 months',
            '6months' => 'Past 6 months',
            default => 'All time',
        };

        $paidOrders = DB::table('orders')->where('status', 'paid');

        if ($selectedOutlet !== 'all') {
            $paidOrders->where('outlet', $selectedOutlet);
        }

        if ($range !== null) {
            $paidOrders->whereBetween('created_at', $range);
        }

        $summary = (clone $paidOrders)
            ->selectRaw('COUNT(DISTINCT customer_id) as visitors, COUNT(*) as orders')
            ->first();

        $dailyVisitors = [];

        if ($period !== 'daily') {
            $visitorRows = (clone $paidOrders)
                ->selectRaw('DATE(created_at) as visit_date, COUNT(DISTINCT customer_id) as visitors')
                ->groupByRaw('DATE(created_at)')
                ->orderBy('visit_date')
                ->get();

            $chartStart = $range[0] ?? (
                $visitorRows->isNotEmpty()
                    ? Carbon::parse($visitorRows->first()->visit_date)
                    : null
            );
            $chartEnd = $range[1] ?? $now->copy()->endOfDay();

            if ($chartEnd->greaterThan($now)) {
                $chartEnd = $now->copy()->endOfDay();
            }

            if ($chartStart !== null) {
                $visitorCountsByDate = $visitorRows->mapWithKeys(fn ($row): array => [
                    $row->visit_date => (int) $row->visitors,
                ])->all();
                $chartStart = $chartStart->copy()->startOfDay();
                $chartEnd = $chartEnd->copy()->startOfDay();
                $dayCount = (int) $chartStart->diffInDays($chartEnd) + 1;
                $labelInterval = match (true) {
                    $dayCount <= 14 => 1,
                    $dayCount <= 45 => 7,
                    $dayCount <= 200 => 14,
                    default => 30,
                };

                for ($index = 0; $chartStart->lte($chartEnd); $chartStart->addDay(), $index++) {
                    $date = $chartStart->toDateString();
                    $dailyVisitors[] = [
                        'date' => $date,
                        'label' => $index % $labelInterval === 0 || $index === $dayCount - 1
                            ? $chartStart->format('M j')
                            : '',
                        'visitors' => $visitorCountsByDate[$date] ?? 0,
                    ];
                }
            }
        }

        $hourExpression = match (DB::connection()->getDriverName()) {
            'sqlite' => "CAST(strftime('%H', created_at) AS INTEGER)",
            default => 'HOUR(created_at)',
        };
        $hourlyOrderRows = (clone $paidOrders)
            ->selectRaw("$hourExpression as hour, COUNT(*) as order_count")
            ->groupByRaw($hourExpression)
            ->orderBy('hour')
            ->get();

        $hourlyOrders = array_fill(0, 24, 0);

        foreach ($hourlyOrderRows as $row) {
            $hourlyOrders[(int) $row->hour] = (int) $row->order_count;
        }

        $peakOrderCount = max($hourlyOrders);
        $peakHours = $peakOrderCount > 0
            ? array_keys(array_filter(
                $hourlyOrders,
                fn (int $orderCount): bool => $orderCount === $peakOrderCount,
            ))
            : [];

        $productSales = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->where('orders.status', 'paid')
            ->where(function ($query): void {
                $query->where('order_items.product_id', '!=', self::B1G1_PRODUCT_ID)
                    ->orWhere(function ($query): void {
                        $query->where('order_items.product_id', self::B1G1_PRODUCT_ID)
                            ->where('order_items.printType', self::B1G1_PAID_PRINT_TYPE);
                    });
            })
            ->when(
                $selectedOutlet !== 'all',
                fn ($query) => $query->where('orders.outlet', $selectedOutlet),
            )
            ->when($range !== null, fn ($query) => $query->whereBetween('orders.created_at', $range))
            ->select('products.id', 'products.name')
            ->selectRaw('COUNT(*) as units_sold')
            ->groupBy('products.id', 'products.name')
            ->orderByDesc('units_sold')
            ->orderBy('products.name')
            ->get()
            ->map(fn ($product): array => [
                'name' => $product->name,
                'units_sold' => (int) $product->units_sold,
            ])
            ->all();
        $bestSellers = array_slice($productSales, 0, 5);
        $picks = $this->boothPicks($selectedOutlet, $range);

        return [
            'period' => $period,
            'periodLabel' => $periodLabel,
            'selectedOutlet' => $selectedOutlet,
            'outletOptions' => $this->outletOptions(),
            'visitorCount' => (int) ($summary->visitors ?? 0),
            'orderCount' => (int) ($summary->orders ?? 0),
            'dailyVisitors' => $dailyVisitors,
            'maxDailyVisitors' => max(1, max(array_column($dailyVisitors, 'visitors') ?: [0])),
            'unitsBought' => array_sum(array_column($productSales, 'units_sold')),
            'hourlyOrders' => $hourlyOrders,
            'peakHours' => $peakHours,
            'peakOrderCount' => $peakOrderCount,
            'maxHourlyOrders' => max(1, $peakOrderCount),
            'bestSellers' => $bestSellers,
            'maxProductUnits' => max(1, $bestSellers[0]['units_sold'] ?? 0),
            'boothSessions' => $picks['sessions'],
            'topFrames' => $picks['frames'],
            'topLayouts' => $picks['layouts'],
        ];
    }

    /**
     * What customers picked on the booths: frames and layouts of finished sessions,
     * from coupon codes (order_items.used_*) and booth QRIS sessions (orders.booth_data).
     * A frame is ranked by its name; "where" lists the products (Drive folders) it was used in.
     *
     * @param  array{0: Carbon, 1: Carbon}|null  $range
     * @return array{sessions: int, frames: array<int, array{name: string, where: string, count: int, share: int}>, layouts: array<int, array{name: string, count: int, share: int}>}
     */
    private function boothPicks(string $selectedOutlet, ?array $range): array
    {
        $picks = [];

        if (Schema::hasColumn('order_items', 'used_frame') && Schema::hasColumn('order_items', 'used_done_at')) {
            $coupon = DB::table('order_items')
                ->leftJoin('orders', 'orders.id', '=', 'order_items.order_id')
                ->whereNotNull('order_items.used_done_at')
                ->when($range !== null, fn ($query) => $query->whereBetween('order_items.used_done_at', $range))
                ->when($selectedOutlet !== 'all', fn ($query) => $query->where(fn ($query) => $query
                    ->where('orders.outlet', $selectedOutlet)
                    ->orWhere('order_items.used_outlet', $selectedOutlet)))
                ->get(['order_items.used_frame as frame', 'order_items.used_layout as layout']);
            foreach ($coupon as $row) {
                $picks[] = [(string) $row->frame, (string) $row->layout];
            }
        }

        if (Schema::hasColumn('orders', 'booth_data')) {
            $sessions = DB::table('orders')
                ->whereNotNull('booth_data')
                ->where('booth_data', 'like', '%"stage":"done"%')
                ->when($range !== null, fn ($query) => $query->whereBetween('created_at', $range))
                ->when($selectedOutlet !== 'all', fn ($query) => $query->where('outlet', $selectedOutlet))
                ->pluck('booth_data');
            foreach ($sessions as $json) {
                $data = json_decode((string) $json, true);
                if (is_array($data)) {
                    $picks[] = [(string) ($data['frame'] ?? ''), (string) ($data['layout_name'] ?? '')];
                }
            }
        }

        $total = count($picks);
        $productNames = $this->productNamesByType();
        $frames = [];
        $layouts = [];
        foreach ($picks as [$frame, $layout]) {
            $frame = trim($frame);
            if ($frame !== '') {
                $folder = str_contains($frame, '/') ? trim(dirname($frame)) : '';
                $name = trim(basename($frame));
                $frames[$name]['count'] = ($frames[$name]['count'] ?? 0) + 1;
                if ($folder !== '' && $folder !== '.') {
                    $frames[$name]['where'][$productNames[$folder] ?? $folder] = true;
                }
            }
            $layout = trim($layout);
            if ($layout !== '') {
                $layouts[$layout] = ($layouts[$layout] ?? 0) + 1;
            }
        }

        uksort($frames, fn ($a, $b): int => ($frames[$b]['count'] <=> $frames[$a]['count']) ?: strnatcasecmp($a, $b));
        uksort($layouts, fn ($a, $b): int => ($layouts[$b] <=> $layouts[$a]) ?: strnatcasecmp($a, $b));
        $share = fn (int $count): int => $total > 0 ? (int) round($count * 100 / $total) : 0;

        return [
            'sessions' => $total,
            'frames' => array_map(fn (string $name): array => [
                'name' => $name,
                'where' => implode(', ', array_keys($frames[$name]['where'] ?? [])),
                'count' => $frames[$name]['count'],
                'share' => $share($frames[$name]['count']),
            ], array_slice(array_keys($frames), 0, 10)),
            'layouts' => array_map(fn (string $name): array => [
                'name' => $name, 'count' => $layouts[$name], 'share' => $share($layouts[$name]),
            ], array_slice(array_keys($layouts), 0, 5)),
        ];
    }

    /**
     * Product names by products.type (the Drive frame folder names): ["105" => "Standar 6 Foto · BIGROOM 6 Photos"].
     *
     * @return array<string, string>
     */
    private function productNamesByType(): array
    {
        $names = [];
        foreach (DB::table('products')->where('type', '!=', 'addon')->orderBy('id')->get(['name', 'type']) as $product) {
            $type = trim((string) $product->type);
            $name = trim((string) $product->name);
            if ($type !== '' && $name !== '' && ! in_array($name, $names[$type] ?? [], true)) {
                $names[$type][] = $name;
            }
        }

        return array_map(fn (array $list): string => implode(' · ', $list), $names);
    }
}
