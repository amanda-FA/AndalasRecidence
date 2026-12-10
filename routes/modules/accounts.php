<?php

use App\Http\Controllers\AccountManagementController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:Admin Layanan|Pimpinan'])->group(function () {
    Route::get('/manajemen-akun', [AccountManagementController::class, 'index'])->name('accounts.index');
    Route::post('/manajemen-akun', [AccountManagementController::class, 'store'])->name('accounts.store');
    Route::put('/manajemen-akun/{akun}', [AccountManagementController::class, 'update'])->name('accounts.update');
    Route::delete('/manajemen-akun/{akun}', [AccountManagementController::class, 'destroy'])->name('accounts.destroy');
});
