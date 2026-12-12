<?php

use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsurePimpinanAccess;
use App\Http\Middleware\PreventStaleFormPages;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {

        $middleware->web(append: [
            \App\Http\Middleware\EnsureAccountIsActive::class,
            EnsurePimpinanAccess::class,
            PreventStaleFormPages::class
        ]);

        // Deny operational access before route model binding can return a 404.
        $middleware->prependToPriorityList(
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            EnsurePimpinanAccess::class
        );

        $middleware->redirectUsersTo(
            fn () => route('portal')
        );

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);

        // Pengecualian CSRF khusus notifikasi Midtrans.
        $middleware->validateCsrfTokens(except: [
            'midtrans/webhook',
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
