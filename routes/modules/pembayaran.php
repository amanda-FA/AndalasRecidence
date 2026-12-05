<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Pendaftaran\StatusPembayaranController;
use App\Http\Controllers\Pendaftaran\PembayaranController;

Route::get('/pendaftaran-hunian/{pendaftaran}/surat-pembayaran', [\App\Http\Controllers\Pendaftaran\PaymentLetterController::class, 'show'])
    ->middleware('auth')->name('payment-letter.show');

Route::middleware(['auth', 'role:Client'])->group(function () {

    Route::post('/pembayaran/status', [StatusPembayaranController::class, 'sync'])
        ->middleware('throttle:12,1')->name('pembayaran.status');

    Route::get('/pembayaran', [
        PembayaranController::class,
        'index'
    ])->name('pembayaran.index');

    Route::post('/pembayaran/tagihan', [
        PembayaranController::class,
        'terbitkan'
    ])->name('pembayaran.terbitkan');

    Route::post('/pembayaran/virtual-account', [
        PembayaranController::class,
        'buatVirtualAccount'
    ])->name('pembayaran.virtual-account');

    // Dipertahankan sementara untuk kompatibilitas
    // tampilan pembayaran sebelumnya.
    Route::post('/pembayaran/simulasi', [
        PembayaranController::class,
        'simulasi'
    ])->name('pembayaran.simulasi');
});
