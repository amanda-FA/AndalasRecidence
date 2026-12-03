<?php

use App\Http\Controllers\Teknisi\TeknisiKerusakanController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:Teknisi'])->prefix('teknisi')->name('teknisi.')->group(function () {
    Route::get('/laporan-kerusakan', [TeknisiKerusakanController::class, 'index'])->name('kerusakan.index');
    Route::get('/laporan-kerusakan/{laporan}', [TeknisiKerusakanController::class, 'show'])->whereNumber('laporan')->name('kerusakan.show');
    Route::get('/laporan-kerusakan/{laporan}/ubah-status', [TeknisiKerusakanController::class, 'editStatus'])->whereNumber('laporan')->name('kerusakan.edit-status');
    Route::put('/laporan-kerusakan/{laporan}/status', [TeknisiKerusakanController::class, 'updateStatus'])->whereNumber('laporan')->name('kerusakan.update-status');
    Route::get('/laporan-kerusakan/{laporan}/cetak-pk', [TeknisiKerusakanController::class, 'cetakPk'])->whereNumber('laporan')->name('kerusakan.cetak-pk');
    Route::get('/laporan-kerusakan/{laporan}/foto', [TeknisiKerusakanController::class, 'photo'])->whereNumber('laporan')->name('kerusakan.photo');
    Route::get('/laporan-kerusakan/{laporan}/bukti', [TeknisiKerusakanController::class, 'buktiPhoto'])->whereNumber('laporan')->name('kerusakan.bukti');
});
