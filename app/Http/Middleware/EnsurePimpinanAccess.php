<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePimpinanAccess
{
    private const REPORT_ROUTES = [
        'dashboard.okupansi',
        'dashboard.okupansi.pdf',
        'dashboard.okupansi.csv',
        'dashboard.keuangan',
        'pimpinan.kinerja-teknisi.index',
        'pimpinan.kinerja-teknisi.show',
    ];

    private const COMMON_ROUTES = [
        'home', 'hunian.index', 'hunian.show', 'login', 'register',
        'portal', 'profile.edit', 'profile.update', 'logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->hasRole('Pimpinan')) {
            $name = $request->route()?->getName();
            $allowed = in_array($name, self::COMMON_ROUTES, true)
                || ($request->isMethodSafe() && in_array($name, self::REPORT_ROUTES, true));

            abort_unless($allowed, 403, 'Anda tidak memiliki hak akses untuk halaman ini.');
        }

        return $next($request);
    }
}
