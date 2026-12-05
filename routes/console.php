<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('repairs:distribute', function () {
    $this->info(app(\App\Services\RepairAssignmentService::class)->retryPending().' laporan didistribusikan.');
})->purpose('Mencoba kembali distribusi laporan kerusakan yang belum mempunyai teknisi');
Schedule::command('repairs:distribute')->everyMinute()->withoutOverlapping();
Artisan::command('payments:reconcile', function () {
    app(\App\Services\PaymentClearanceService::class)->reconcilePending();
    $this->info('Status pembayaran, antrean verifikasi, dan surat pelunasan diperbarui.');
});
Schedule::command('payments:reconcile')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
