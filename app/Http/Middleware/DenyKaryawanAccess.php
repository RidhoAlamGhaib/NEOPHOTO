<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Penjaga halaman kasir: butuh login, dan akun karyawan maupun HRD ditolak
 * karena keduanya tidak pegang produk atau penjualan. Karyawan dilempar ke
 * halaman absen, HRD ke dashboard absensi.
 */
class DenyKaryawanAccess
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

        if ($user->isKaryawan()) {
            return redirect()->route('absen');
        }

        if ($user->isKeyGenerator()) {
            return redirect()->route('dashboard');
        }

        if ($user->isHrd()) {
            return redirect()->route('attendance.dashboard');
        }

        return $next($request);
    }
}
