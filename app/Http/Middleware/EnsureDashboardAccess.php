<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The /dashboard page (and its Livewire requests): every office account. What each one sees
 * on it is set on "Hak Akses Dashboard"; kasir and karyawan accounts never get in.
 */
class EnsureDashboardAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return redirect('/login');
        }

        // Karyawan hanya punya halaman absen, jadi diarahkan ke sana daripada
        // dibalikin ke form login padahal sudah masuk.
        if ($user->isKaryawan()) {
            return redirect()->route('absen');
        }

        if (! $user->isOffice()) {
            return redirect('/login');
        }

        return $next($request);
    }
}
