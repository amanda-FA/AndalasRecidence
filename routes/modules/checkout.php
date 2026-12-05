<?php

use App\Http\Controllers\Checkout\CheckoutLetterController;
use App\Http\Controllers\Checkout\InspectionEvidenceController;
use App\Http\Controllers\Checkout\PengajuanCheckoutController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::get('/checkout/{pengajuan}/surat/{type}', [CheckoutLetterController::class, 'show'])->name('checkout.letter');
    Route::get('/pemeriksaan/{pengecekan}/fasilitas/{detail}/foto', [InspectionEvidenceController::class, 'show'])->whereNumber('detail')->name('inspection.photo');
    Route::get('/checkout', [PengajuanCheckoutController::class, 'index'])->name('checkout.index');
    Route::get('/client/checkout', [PengajuanCheckoutController::class, 'index'])->name('client.checkout');
    Route::post('/checkout', [PengajuanCheckoutController::class, 'store'])->name('checkout.store');
    Route::get('/checkout/surat-bebas/download', [PengajuanCheckoutController::class, 'downloadSurat'])->name('checkout.surat-bebas.download');
    Route::get('/checkout/surat-bebas/preview', [PengajuanCheckoutController::class, 'previewSurat'])->name('checkout.surat-bebas.preview');
});
