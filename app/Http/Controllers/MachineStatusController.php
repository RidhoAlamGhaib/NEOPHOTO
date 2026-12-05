<?php

namespace App\Http\Controllers;

use App\Services\BoothStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Dashboard "Kondisi mesin" (admin): which booths are running, what they show,
 * paper left and printer state. The page refreshes itself every 30 seconds.
 */
class MachineStatusController extends Controller
{
    public function index(Request $request, BoothStatus $status): View|RedirectResponse
    {
        if (! in_array($request->user()->outlet, ['admin', 'superadmin'], true)) {
            return redirect()->route('dashboard');
        }

        return view('machines', ['machines' => $status->all(), 'lowPaper' => BoothStatus::LOW_PAPER]);
    }
}
