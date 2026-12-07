<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Penjaga dashboard absensi. Yang boleh masuk: admin, superadmin, marketing,
 * dan HRD. HRD tidak lolos EnsureDashboardAccess karena dia tidak pegang
 * penjualan, jadi halaman absensi punya penjaganya sendiri.
 */
class EnsureAbsensiAccess
{
    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->guest(route('login'));
        }

        // Karyawan hanya punya halaman absen, jadi diarahkan ke sana daripada
        // dibalikin ke form login padahal sudah masuk.
        if ($user->isKaryawan()) {
            return redirect()->route('absen');
        }

        if (! $user->canManageAbsensi()) {
            return redirect('/login');
        }

        return $next($request);
    }
}
