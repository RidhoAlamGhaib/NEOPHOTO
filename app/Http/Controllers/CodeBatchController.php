<?php

namespace App\Http\Controllers;

use App\Models\CodeBatch;
use App\Models\Product;
use App\Services\BulkCodeService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Bulk Kode" (superadmin): make many codes at once for a CGV site or an event,
 * download them, and delete the ones nobody used.
 */
class CodeBatchController extends Controller
{
    public function index(Request $request, BulkCodeService $bulk): View
    {
        return view('dashboard.code-batches', [
            'batches' => $bulk->batches(),
            'products' => $this->products(),
            'kinds' => CodeBatch::KINDS,
            'max' => BulkCodeService::MAX_QUANTITY,
            'fresh' => $request->session()->get('fresh_batch'),
            'knownNames' => $this->knownNames(),
        ]);
    }

    public function store(Request $request, BulkCodeService $bulk): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(CodeBatch::KINDS))],
            'name' => ['required', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:120'],
            'product_id' => ['required', 'integer', Rule::in($this->products()->pluck('id')->all())],
            'own_layout' => ['required', 'boolean'],
            'print_count' => ['required', 'integer', 'min:1', 'max:20'],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.BulkCodeService::MAX_QUANTITY],
        ]);
        $data['own_layout'] = $request->boolean('own_layout');

        try {
            $batch = $bulk->create($request->user(), $data);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['quantity' => $e->getMessage()]);
        }

        return redirect()->route('code-batches.index')
            ->with('status', number_format($batch->quantity)." kode untuk {$batch->name} sudah dibuat.")
            ->with('fresh_batch', $batch->id);
    }

    public function export(CodeBatch $batch, BulkCodeService $bulk): StreamedResponse
    {
        return $bulk->export($batch);
    }

    public function destroy(CodeBatch $batch, BulkCodeService $bulk): RedirectResponse
    {
        ['deleted' => $deleted, 'kept' => $kept] = $bulk->deleteUnused($batch);

        return redirect()->route('code-batches.index')->with('status', number_format($deleted)
            ." kode {$batch->name} yang belum dipakai sudah dihapus."
            .($kept ? ' '.number_format($kept).' kode yang sudah dipakai tetap disimpan.' : ''));
    }

    /**
     * Names already used for CGV sites and events, suggested in the form so a site is
     * always written the same way (the "Sisa Kode CGV" box groups by this name).
     *
     * @return array<string, list<string>>
     */
    private function knownNames(): array
    {
        $names = fn (string $prefix): array => DB::table('orders')
            ->join('customers', 'customers.id', '=', 'orders.customer_id')
            ->where('orders.order-UC', 'like', $prefix.'%')
            ->distinct()->orderBy('customers.name')->pluck('customers.name')->all();

        return ['cgv' => $names('site-'), 'event' => $names('event-')];
    }

    /** Products a code can be for (no add-ons, no ID/visa 111), like the manual generator. */
    private function products()
    {
        return Product::query()->whereNot('type', 'addon')->where('type', '!=', '111')
            ->orderBy('type')->orderBy('id')->get(['id', 'name', 'type']);
    }
}
