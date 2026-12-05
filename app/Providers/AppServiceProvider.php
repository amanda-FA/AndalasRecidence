<?php

namespace App\Providers;

use App\Models\Pembayaran;
use App\Models\PendaftaranHunian;
use App\Models\Pengguna;
use App\Services\PaymentClearanceService;
use App\Services\RepairAssignmentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Pembayaran::saved(function ($payment) {
            if (! Schema::hasTable('surat_pembayaran')) {
                return;
            }
            DB::afterCommit(function () use ($payment) {
                $record = PendaftaranHunian::find($payment->id_pendaftaran);
                if ($record) {
                    app(PaymentClearanceService::class)->sync($record);
                }
            });
        });
        Pengguna::saved(function ($user) {
            if (($user->wasRecentlyCreated || $user->wasChanged(['status_aktif', 'id_role'])) && $user->status_aktif
                && $user->role()->where('nama_role', 'Teknisi')->exists()) {
                DB::afterCommit(fn () => app(RepairAssignmentService::class)->retryPending());
            }
        });
    }
}
