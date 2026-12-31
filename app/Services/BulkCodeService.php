<?php

namespace App\Services;

use App\Models\CodeBatch;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Bulk Kode": many coupon codes at once for a CGV site or an event.
 *
 * Every code is its own order (status manual, total 0) with one item, like the CGV codes
 * imported before: the customer is the site or event, order-UC is "site-<slug>-<code>"
 * (CGV, so the "Sisa Kode CGV" box counts them) or "event-<slug>-<code>". Without a
 * print type the guest picks the layout at the booth.
 */
class BulkCodeService
{
    public const MAX_QUANTITY = 5000;

    private const ORDER_STATUS = 'manual';

    public function __construct(private TransactionCodeGenerator $codes) {}

    /**
     * @param  array{kind: string, name: string, note?: ?string, product_id: int, own_layout: bool, print_count: int, quantity: int}  $data
     */
    public function create(User $by, array $data): CodeBatch
    {
        $product = Product::findOrFail($data['product_id']);
        $codes = $this->codes->generateBulk($data['quantity']);
        if ($codes === null) {
            throw new RuntimeException('Tidak bisa membuat kode unik sebanyak itu, coba lagi.');
        }

        $name = trim($data['name']);
        $prefix = ($data['kind'] === 'cgv' ? 'site-' : 'event-').(Str::slug($name) ?: 'tanpa-nama').'-';
        $printType = $data['own_layout'] ? null : (string) $product->type;

        return DB::transaction(function () use ($by, $data, $product, $codes, $name, $prefix, $printType): CodeBatch {
            $batch = CodeBatch::create([
                'kind' => $data['kind'],
                'name' => $name,
                'note' => $data['note'] ?? null,
                'product_id' => $product->id,
                'print_type' => $printType,
                'print_count' => $data['print_count'],
                'quantity' => count($codes),
                'created_by' => $by->id,
            ]);
            $customerId = $this->customerFor($name);
            $now = Carbon::now()->format('Y-m-d H:i:s');

            foreach (array_chunk($codes, 500) as $chunk) {
                DB::table('orders')->insert(array_map(fn (string $code): array => [
                    'customer_id' => $customerId,
                    'status' => self::ORDER_STATUS,
                    'order-UC' => $prefix.$code,
                    'outlet' => $name,
                    'total' => '0',
                    'code_batch_id' => $batch->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk));

                $orderIds = DB::table('orders')->where('code_batch_id', $batch->id)
                    ->whereIn('order-UC', array_map(fn (string $c): string => $prefix.$c, $chunk))
                    ->pluck('id', 'order-UC');
                DB::table('order_items')->insert(array_map(fn (string $code): array => [
                    'order_id' => $orderIds[$prefix.$code],
                    'product_id' => $product->id,
                    'printType' => $printType,
                    'printCount' => $data['print_count'],
                    'code' => $code,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk));
            }

            return $batch;
        });
    }

    /**
     * Batches, newest first, with how many of their codes are left and used.
     *
     * @return Collection<int, CodeBatch>
     */
    public function batches(): Collection
    {
        $batches = CodeBatch::with(['product:id,name,type', 'creator:id,name'])->latest('id')->get();
        $stats = $this->usage($batches->pluck('id')->all());
        foreach ($batches as $batch) {
            $batch->setAttribute('left_count', (int) ($stats[$batch->id]->total ?? 0) - (int) ($stats[$batch->id]->used ?? 0));
            $batch->setAttribute('used_count', (int) ($stats[$batch->id]->used ?? 0));
        }

        return $batches;
    }

    /**
     * Delete the codes of a batch nobody used yet. Used codes stay (they are history);
     * the batch itself goes once nothing of it is left.
     *
     * @return array{deleted: int, kept: int}
     */
    public function deleteUnused(CodeBatch $batch): array
    {
        return DB::transaction(function () use ($batch): array {
            $used = $this->usedOrderIds($batch);
            $ids = DB::table('orders')->where('code_batch_id', $batch->id)
                ->whereNotIn('id', $used)->pluck('id')->all();
            foreach (array_chunk($ids, 1000) as $chunk) {
                DB::table('order_items')->whereIn('order_id', $chunk)->delete();
                DB::table('orders')->whereIn('id', $chunk)->delete();
            }

            if ($used === []) {
                $batch->delete();
            } else {
                $batch->increment('deleted_count', count($ids));
            }

            return ['deleted' => count($ids), 'kept' => count($used)];
        });
    }

    /**
     * The codes of a batch as a CSV that opens straight in Excel (";" and a UTF-8 BOM).
     */
    public function export(CodeBatch $batch): StreamedResponse
    {
        $hasUsed = Schema::hasColumn('order_items', 'used_at');
        $hasMachine = Schema::hasColumn('order_items', 'used_machine');
        $file = 'kode-'.$batch->kind.'-'.(Str::slug($batch->name) ?: 'batch').'-'.$batch->id.'.csv';
        $layout = $batch->print_type ?? 'pilih sendiri di booth';
        $product = $batch->product?->name ?? '-';

        return response()->streamDownload(function () use ($batch, $hasUsed, $hasMachine, $layout, $product): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['No', 'Kode', CodeBatch::KINDS[$batch->kind] ?? 'Nama', 'Produk', 'Layout', 'Jumlah cetak',
                'Status', 'Dipakai pada', 'Mesin', 'Batch'], ';');
            $n = 0;
            DB::table('order_items')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->where('orders.code_batch_id', $batch->id)
                ->orderBy('order_items.id')
                ->select(array_merge(['order_items.id', 'order_items.code', 'order_items.printCount'],
                    $hasUsed ? ['order_items.used_at'] : [], $hasMachine ? ['order_items.used_machine'] : []))
                ->chunkById(1000, function (Collection $rows) use ($out, $batch, $layout, $product, &$n): void {
                    foreach ($rows as $row) {
                        $used = $row->used_at ?? null;
                        fputcsv($out, [++$n, $row->code, $batch->name, $product, $layout, $row->printCount,
                            $used ? 'Sudah dipakai' : 'Belum dipakai', $used ?: '', $row->used_machine ?? '',
                            '#'.$batch->id.($batch->note ? ' '.$batch->note : '')], ';');
                    }
                }, 'order_items.id', 'id');
            fclose($out);
        }, $file, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, object{total: int, used: int}>
     */
    private function usage(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $usedSql = Schema::hasColumn('order_items', 'used_at')
            ? 'SUM(CASE WHEN order_items.used_at IS NOT NULL THEN 1 ELSE 0 END)' : '0';

        return DB::table('orders')
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->whereIn('orders.code_batch_id', $ids)
            ->groupBy('orders.code_batch_id')
            ->selectRaw("orders.code_batch_id as batch, COUNT(*) as total, {$usedSql} as used")
            ->get()
            ->keyBy('batch')
            ->all();
    }

    /**
     * @return list<int>
     */
    private function usedOrderIds(CodeBatch $batch): array
    {
        if (! Schema::hasColumn('order_items', 'used_at')) {
            return [];
        }

        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.code_batch_id', $batch->id)
            ->whereNotNull('order_items.used_at')
            ->pluck('orders.id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The site / event as the customer that owns the codes. An existing one is reused only
     * when it already owns site/event codes (or was made here), never a real guest who
     * happens to have that name.
     */
    private function customerFor(string $name): int
    {
        $existing = DB::table('customers')
            ->where('name', $name)
            ->where(fn ($q) => $q->where('telp', 'like', '-bulk-%')
                ->orWhereExists(fn ($o) => $o->select(DB::raw(1))->from('orders')
                    ->whereColumn('orders.customer_id', 'customers.id')
                    ->where(fn ($w) => $w->where('orders.order-UC', 'like', 'site-%')
                        ->orWhere('orders.order-UC', 'like', 'event-%'))))
            ->orderBy('id')
            ->value('id');
        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('customers')->insertGetId([
            'name' => $name,
            'telp' => '-bulk-'.(Str::slug($name) ?: 'kode').'-',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
