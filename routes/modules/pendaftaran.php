<?php

use App\Http\Controllers\Pendaftaran\PendaftaranHunianController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:Client'])->group(function () {
    Route::get('/pendaftaran-hunian/{pendaftaran}/dokumen', [PendaftaranHunianController::class, 'editDocuments'])->name('pendaftaran.documents.edit');
    Route::put('/pendaftaran-hunian/{pendaftaran}/dokumen', [PendaftaranHunianController::class, 'updateDocuments'])->name('pendaftaran.documents.update');
    Route::get('/pendaftaran-hunian/{pendaftaran}/berkas/{berkas}', [PendaftaranHunianController::class, 'document'])->name('pendaftaran.document');
    Route::get('/pendaftaran-hunian', [
        PendaftaranHunianController::class,
        'create',
    ])->name('pendaftaran.create');

    Route::post('/pendaftaran-hunian', [
        PendaftaranHunianController::class,
        'store',
    ])->name('pendaftaran.store');
});
