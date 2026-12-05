<?php

namespace App\Http\Controllers;

use App\Services\BoothStatus;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "Kondisi mesin": which booths are running, what they show, paper left and
 * printer state. Open to every signed-in user (also shown in the dashboards).
 */
class MachineStatusController extends Controller
{
    /**
     * Full page; its Update button reloads it.
     */
    public function index(Request $request, BoothStatus $status): View
    {
        return view('machines', [
            'machines' => $status->all(), 'lowPaper' => BoothStatus::LOW_PAPER,
            'selected' => $this->outlet($request),
        ]);
    }

    /**
     * Only the cards: the dashboards load them again when Update is pressed.
     */
    public function panel(Request $request, BoothStatus $status): View
    {
        return view('dashboard.partials.machines-panel', [
            'machines' => $status->all(), 'lowPaper' => BoothStatus::LOW_PAPER,
            'selected' => $this->outlet($request),
        ]);
    }

    /**
     * Outlet picked with the buttons above the cards ("" = all), kept across Update.
     */
    private function outlet(Request $request): string
    {
        return mb_substr(trim((string) $request->query('outlet', '')), 0, 60);
    }
}
