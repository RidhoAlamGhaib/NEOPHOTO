<?php

namespace App\Http\Controllers;

use App\Services\BoothStatus;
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
    public function index(BoothStatus $status): View
    {
        return view('machines', ['machines' => $status->all(), 'lowPaper' => BoothStatus::LOW_PAPER]);
    }

    /**
     * Only the cards: the dashboards load them again when Update is pressed.
     */
    public function panel(BoothStatus $status): View
    {
        return view('dashboard.partials.machines-panel', [
            'machines' => $status->all(), 'lowPaper' => BoothStatus::LOW_PAPER,
        ]);
    }
}
