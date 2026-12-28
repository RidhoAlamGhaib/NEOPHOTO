<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureDashboardAccess
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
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

        // HRD cuma pegang absensi, jadi dilempar ke halaman absensi daripada
        // dibalikin ke form login padahal akunnya sah.
        if ($user->isHrd()) {
            return redirect()->route('attendance.dashboard');
        }

        if ($user->isKeyGenerator()) {
            return $request->routeIs('dashboard')
                ? $next($request)
                : redirect()->route('dashboard');
        }

        if (! in_array($user->outlet, User::ADMIN_OUTLETS, true)) {
            return redirect('/login');
        }

        return $next($request);
    }
}
