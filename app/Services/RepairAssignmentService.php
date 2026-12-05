<?php

namespace App\Services;

use App\Models\LaporanKerusakan;
use App\Models\Pengguna;
use App\Models\PenugasanPerbaikan;
use App\Models\RiwayatPerbaikan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RepairAssignmentService
{
    public function receive(LaporanKerusakan $report): void
    {
        DB::transaction(function () use ($report) {
            $this->lock();
            $record = LaporanKerusakan::whereKey($report->id_laporan)->lockForUpdate()->firstOrFail();
            if (! $record->diterima_pada) {
                $record->update(['diterima_pada' => now(), 'status_perbaikan' => 'menunggu_distribusi']);
                foreach (['dibuat' => $record->tanggal_lapor, 'diterima' => $record->diterima_pada] as $stage => $time) {
                    RiwayatPerbaikan::create(['id_laporan' => $record->id_laporan, 'id_pengguna' => $record->id_pengguna,
                        'status_perbaikan' => $stage, 'waktu_perubahan' => $time, 'otomatis' => $stage === 'diterima',
                        'catatan' => $stage === 'dibuat' ? $record->deskripsi : 'Laporan diterima otomatis oleh sistem.']);
                }
            }
            $this->distributeLocked();
        }, 3);
    }

    public function retryPending(): int
    {
        if (! Schema::hasTable('repair_dispatch_locks')) {
            return 0;
        }

        return DB::transaction(function () {
            $this->lock();

            return $this->distributeLocked();
        }, 3);
    }

    public function lock(): void
    {
        DB::table('repair_dispatch_locks')->where('id', 1)->lockForUpdate()->first();
    }

    private function distributeLocked(): int
    {
        $pending = LaporanKerusakan::whereIn('status_perbaikan', ['diajukan', 'menunggu', 'menunggu_distribusi'])
            ->whereDoesntHave('penugasanPerbaikans', fn ($q) => $q->where('aktif', true))
            ->orderBy('tanggal_lapor')->orderBy('id_laporan')->lockForUpdate()->get();
        $technicians = Pengguna::whereHas('role', fn ($q) => $q->where('nama_role', 'Teknisi'))
            ->where('status_aktif', true)->orderBy('id_pengguna')->lockForUpdate()->get();
        $count = 0;
        foreach ($pending as $report) {
            $chosen = $technicians->sort(function ($left, $right) {
                $metrics = fn ($tech) => [
                    PenugasanPerbaikan::where('id_pengguna', $tech->id_pengguna)->where('aktif', true)
                        ->whereHas('laporanKerusakan', fn ($q) => $q->whereNotIn('status_perbaikan', ['selesai', 'dibatalkan']))->count(),
                    PenugasanPerbaikan::where('id_pengguna', $tech->id_pengguna)->max('waktu_penugasan') ?? '',
                    $tech->id_pengguna,
                ];

                return $metrics($left) <=> $metrics($right);
            })->first();
            if (! $chosen) {
                break;
            }
            $time = now();
            PenugasanPerbaikan::create(['id_laporan' => $report->id_laporan, 'id_pengguna' => $chosen->id_pengguna,
                'aktif' => true, 'laporan_aktif_id' => $report->id_laporan, 'waktu_penugasan' => $time, 'waktu_perubahan' => $time]);
            $report->update(['status_perbaikan' => 'ditugaskan']);
            RiwayatPerbaikan::create(['id_laporan' => $report->id_laporan, 'id_pengguna' => $chosen->id_pengguna,
                'status_perbaikan' => 'ditugaskan', 'waktu_perubahan' => $time, 'otomatis' => true,
                'catatan' => 'Distribusi otomatis berdasarkan beban kerja aktif paling sedikit.']);
            $count++;
        }

        return $count;
    }
}
