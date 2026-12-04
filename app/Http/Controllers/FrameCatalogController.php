<?php

namespace App\Http\Controllers;

use App\Services\FrameCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class FrameCatalogController extends Controller
{
    /**
     * Public page: the frames available on the booths, one section per product
     * (QR at the outlets, Instagram bio).
     */
    public function index(FrameCatalog $catalog): View
    {
        $sections = $this->sections($catalog->groups());

        return view('frames', [
            'sections' => $sections,
            'count' => array_sum(array_map(fn (array $s): int => count($s['frames']), $sections)),
            'newDays' => (int) config('services.frames.new_days', 14),
        ]);
    }

    /**
     * Dashboard: why the catalog is empty (settings, Google's answer, what to change).
     */
    public function check(FrameCatalog $catalog): View
    {
        return view('frames-check', ['d' => $catalog->diagnose()]);
    }

    /**
     * A Drive sub-folder is named after a product type ("101", "104", ...): its section is
     * titled with the names of the active products of that type, in product type order.
     * Folders no product uses come next under their own name, loose frames last.
     *
     * @param  array<int, array{folder: string, frames: array<int, array<string, mixed>>}>  $groups
     * @return array<int, array{slug: string, title: string, frames: array<int, array<string, mixed>>}>
     */
    private function sections(array $groups): array
    {
        if ($groups === []) {
            return [];
        }

        $names = $this->productNamesByType();
        $sections = [];
        foreach ($groups as $group) {
            $folder = $group['folder'];
            $products = $folder === '' ? [] : ($names[$folder] ?? []);
            $sections[] = [
                'slug' => 'paket-'.($folder === '' ? 'lainnya' : substr(md5($folder), 0, 8)),
                'title' => $products !== [] ? implode(' · ', $products)
                    : ($folder === '' ? 'Lainnya' : $this->label($folder)),
                'frames' => $group['frames'],
                'rank' => $products !== [] ? 0 : ($folder === '' ? 2 : 1),
                'folder' => $folder,
            ];
        }

        usort($sections, fn (array $a, array $b): int => ($a['rank'] <=> $b['rank'])
            ?: strnatcmp($a['folder'], $b['folder']));

        return array_map(fn (array $s): array => [
            'slug' => $s['slug'], 'title' => $s['title'], 'frames' => $s['frames'],
        ], $sections);
    }

    /**
     * Active products (not add-ons) by type: ["103" => ["Standar 4 Foto", "BIGROOM 4 Photos"], ...].
     *
     * @return array<string, array<int, string>>
     */
    private function productNamesByType(): array
    {
        $query = DB::table('products')->where('type', '!=', 'addon')->orderBy('id');
        if (Schema::hasColumn('products', 'Status')) {
            $query->where(fn ($q) => $q->whereNull('Status')->orWhereRaw('LOWER(TRIM(`Status`)) = ?', ['active']));
        }

        $names = [];
        foreach ($query->get(['name', 'type']) as $product) {
            $type = trim((string) $product->type);
            $name = trim((string) $product->name);
            if ($type !== '' && $name !== '' && ! in_array($name, $names[$type] ?? [], true)) {
                $names[$type][] = $name;
            }
        }

        return $names;
    }

    private function label(string $folder): string
    {
        $name = trim((string) preg_replace('/[\s_\-]+/', ' ', $folder));

        return mb_strtoupper(mb_substr($name, 0, 1)).mb_substr($name, 1);
    }
}
