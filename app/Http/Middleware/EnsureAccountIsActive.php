<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user() && ! $request->user()->status_aktif) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'Akun Anda telah dinonaktifkan.'], 401)
                : redirect()->route('login')->withErrors(['email' => 'Akun Anda telah dinonaktifkan. Hubungi Admin Layanan.']);
        }

        return $next($request);
    }
}
