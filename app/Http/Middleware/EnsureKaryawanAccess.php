<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman absen hanya untuk akun dengan role karyawan. Akun kasir dan admin
 * dilempar ke halaman masing-masing supaya tidak ada absen atas nama outlet.
 */
class EnsureKaryawanAccess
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

        if (! $user->isKaryawan()) {
            return redirect('/');
        }

        // Karyawan yang sudah dinonaktifkan tidak bisa absen lagi, tapi
        // riwayatnya tetap tersimpan.
        if (! $user->is_active) {
            abort(403, 'Akun karyawan ini sudah tidak aktif.');
        }

        return $next($request);
    }
}
