<?php

namespace App\Http\Controllers;

use App\Services\FrameCatalog;
use Illuminate\View\View;

class FrameCatalogController extends Controller
{
    /**
     * Public page: the frames available on the booths (QR at the outlets, Instagram bio).
     */
    public function index(FrameCatalog $catalog): View
    {
        $themes = $catalog->themes();

        return view('frames', [
            'themes' => $themes,
            'count' => array_sum(array_map(fn (array $theme): int => count($theme['frames']), $themes)),
            'newDays' => (int) config('services.frames.new_days', 14),
        ]);
    }
}
