<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Kerusakan\LaporanKerusakanController;
use App\Http\Controllers\Kerusakan\MonitoringLaporanController;
use App\Http\Controllers\Kerusakan\KinerjaTeknisiController;

Route::middleware('auth')->group(function () {
    Route::get('/kerusakan/{laporan}/foto-awal', [\App\Http\Controllers\Kerusakan\RepairEvidenceController::class, 'show'])->name('repair.initial-photo');
    Route::get('/kerusakan/{laporan}/riwayat/{riwayat}/foto', [\App\Http\Controllers\Kerusakan\RepairEvidenceController::class, 'show'])->whereNumber('riwayat')->name('repair.evidence');
});

Route::middleware(['auth', 'role:Client'])->group(function () {
    Route::get('/lapor-kerusakan', [LaporanKerusakanController::class, 'index'])->name('kerusakan.index');
    Route::post('/lapor-kerusakan', [LaporanKerusakanController::class, 'store'])->name('kerusakan.store');
    Route::get('/lapor-kerusakan/{laporan}/foto', [LaporanKerusakanController::class, 'photo'])->name('kerusakan.photo');
    Route::get('/lapor-kerusakan/{laporan}/bukti', [LaporanKerusakanController::class, 'bukti'])->name('kerusakan.bukti');
});

Route::middleware(['auth', 'role:Pimpinan'])->prefix('pimpinan')->name('pimpinan.')->group(function () {
    Route::get('/monitoring-kerusakan', [MonitoringLaporanController::class, 'index'])->name('monitoring-kerusakan.index');
    Route::get('/monitoring-kerusakan/{laporan}', [MonitoringLaporanController::class, 'show'])->whereNumber('laporan')->name('monitoring-kerusakan.show');
    Route::get('/monitoring-kerusakan/{laporan}/foto', [MonitoringLaporanController::class, 'photo'])->whereNumber('laporan')->name('monitoring-kerusakan.photo');
    Route::get('/monitoring-kerusakan/{laporan}/bukti', [MonitoringLaporanController::class, 'buktiPhoto'])->whereNumber('laporan')->name('monitoring-kerusakan.bukti');
    Route::get('/kinerja-teknisi', [KinerjaTeknisiController::class, 'index'])->name('kinerja-teknisi.index');
    Route::get('/kinerja-teknisi/{teknisi}', [KinerjaTeknisiController::class, 'show'])->whereNumber('teknisi')->name('kinerja-teknisi.show');
});
