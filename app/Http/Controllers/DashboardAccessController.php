<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DashboardAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * "Hak Akses Dashboard": which part of the dashboard each role sees, and exceptions for one
 * person. Superadmin only; superadmin itself always sees everything.
 */
class DashboardAccessController extends Controller
{
    public function index(DashboardAccess $access): View
    {
        $people = User::query()
            ->whereIn('outlet', array_keys(DashboardAccess::ROLES))
            ->where(fn ($q) => $q->whereNull('role')->orWhere('role', '!=', User::ROLE_KARYAWAN))
            ->orderBy('name')
            ->get(['id', 'name', 'outlet']);

        return view('dashboard.access', [
            'sections' => DashboardAccess::SECTIONS,
            'superadminOnly' => DashboardAccess::SUPERADMIN_ONLY,
            'roles' => DashboardAccess::ROLES,
            'matrix' => $access->roleMatrix(),
            'exceptions' => $access->exceptions(),
            'people' => $people,
        ]);
    }

    public function update(Request $request, DashboardAccess $access): RedirectResponse
    {
        $data = $request->validate([
            'sections' => ['nullable', 'array'],
            'sections.*' => ['array'],
            'sections.*.*' => [Rule::in(array_keys(DashboardAccess::SECTIONS))],
        ]);

        $access->saveRoleMatrix($data['sections'] ?? []);

        return back()->with('status', 'Hak akses per peran sudah disimpan.');
    }

    public function storeException(Request $request, DashboardAccess $access): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')
                ->whereIn('outlet', array_keys(DashboardAccess::ROLES))],
            'section' => ['required', Rule::in(array_keys(DashboardAccess::SECTIONS))],
            'allowed' => ['required', 'boolean'],
        ]);

        $person = User::findOrFail($data['user_id']);
        abort_if($person->isKaryawan(), 422);
        $access->setException($person, $data['section'], (bool) $data['allowed']);

        return back()->with('status', "Pengecualian untuk {$person->name} sudah disimpan.");
    }

    public function destroyException(int $exception, DashboardAccess $access): RedirectResponse
    {
        $access->removeException($exception);

        return back()->with('status', 'Pengecualian sudah dihapus.');
    }
}
