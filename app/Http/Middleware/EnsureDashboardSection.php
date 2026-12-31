<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A page or download that is one part of the dashboard: only for office accounts that may see
 * that part ("Hak Akses Dashboard"). Use as EnsureDashboardSection::class.':export_orders'.
 */
class EnsureDashboardSection
{
    public function handle(Request $request, Closure $next, string $section): Response
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->guest(route('login'));
        }

        if ($user->isKaryawan()) {
            return redirect()->route('absen');
        }

        if (! $user->isOffice()) {
            return redirect('/login');
        }

        if (! $user->canSee($section)) {
            // A link someone was not given: back to their own dashboard. A form post: refused.
            abort_unless($request->isMethod('GET'), 403);

            return redirect()->route('dashboard');
        }

        return $next($request);
    }
}
