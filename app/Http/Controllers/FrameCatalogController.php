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
        return view('frames', [
            'frames' => $catalog->frames(),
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
}
