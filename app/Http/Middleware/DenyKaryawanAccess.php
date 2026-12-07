<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Penjaga halaman kasir: butuh login, dan akun karyawan ditolak karena mereka
 * hanya boleh membuka halaman absen, bukan produk atau penjualan.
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

        return $next($request);
    }
}
