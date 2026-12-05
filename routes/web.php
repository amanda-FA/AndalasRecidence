<?php

use Illuminate\Support\Facades\Route;
use App\Http\Middleware\PreventStaleFormPages;
use App\Http\Controllers\Pendaftaran\MidtransWebhookController;

require __DIR__.'/modules/landing.php';

require __DIR__.'/modules/auth.php';
require __DIR__.'/modules/accounts.php';
require __DIR__.'/modules/dashboard.php';
require __DIR__.'/modules/gedung.php';
require __DIR__.'/modules/periode.php';
require __DIR__.'/modules/verifikasi_pendaftaran.php';
require __DIR__.'/modules/pendaftaran.php';
require __DIR__.'/modules/penempatan.php';
require __DIR__.'/modules/kerusakan.php';
require __DIR__.'/modules/teknisi.php';
require __DIR__.'/modules/pembayaran.php';
require __DIR__.'/modules/checkout.php';
require __DIR__.'/modules/verifikasi_checkout.php';

require __DIR__.'/modules/go.php';

/*
|--------------------------------------------------------------------------
| Midtrans Sandbox Webhook
|--------------------------------------------------------------------------
*/

Route::post('/midtrans/webhook', [
    MidtransWebhookController::class,
    'handle'
])
    ->withoutMiddleware([
        PreventStaleFormPages::class,
    ])
    ->middleware('throttle:60,1')
    ->name('midtrans.webhook');
