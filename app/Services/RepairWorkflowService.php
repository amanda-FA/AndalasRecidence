<?php

namespace App\Services;

use App\Models\LaporanKerusakan;
use App\Models\PenugasanPerbaikan;
use App\Models\RiwayatPerbaikan;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class RepairWorkflowService
{
    public function advance(int $reportId, int $technicianId, string $next, UploadedFile $photo, ?string $note): void
    {
        $path = null;
        try {
            DB::transaction(function () use ($reportId, $technicianId, $next, $photo, $note, &$path) {
                app(RepairAssignmentService::class)->lock();
                $report = LaporanKerusakan::whereKey($reportId)->lockForUpdate()->firstOrFail();
                $assignment = PenugasanPerbaikan::where('id_laporan', $reportId)->where('aktif', true)->lockForUpdate()->first();
                abort_unless($assignment && $assignment->id_pengguna === $technicianId, 404);
                $expected = match ($report->status_perbaikan) {
                    'ditugaskan', 'tertunda' => 'dalam_pengerjaan', 'dalam_pengerjaan', 'diproses' => 'selesai', default => null,
                };
                if (! $expected || $next !== $expected) {
                    throw ValidationException::withMessages(['status_perbaikan' => 'Tahap pekerjaan harus dilanjutkan berurutan. Muat ulang halaman.']);
                }
                $path = $photo->store('bukti-perbaikan/'.$reportId.'/'.$next, 'local');
                if (! $path) {
                    throw ValidationException::withMessages(['bukti_perbaikan' => 'Foto belum berhasil disimpan.']);
                }
                $time = now();
                $report->update(['status_perbaikan' => $next, 'tanggal_selesai' => $next === 'selesai' ? $time : null]);
                $assignment->update(['catatan' => $note, 'alasan_tertunda' => null, 'bukti_perbaikan' => $path, 'waktu_perubahan' => $time]);
                RiwayatPerbaikan::create(['id_laporan' => $reportId, 'id_pengguna' => $technicianId, 'status_perbaikan' => $next,
                    'catatan' => $note, 'bukti_perbaikan' => $path, 'waktu_perubahan' => $time, 'otomatis' => false]);
                $facility = $report->fasilitas()->lockForUpdate()->first();
                if ($facility) {
                    $open = LaporanKerusakan::where('id_fasilitas', $facility->id_fasilitas)->whereNotIn('status_perbaikan', ['selesai', 'dibatalkan'])->exists();
                    $facility->update(['kondisi' => $open ? 'Dalam Perbaikan' : 'Baik']);
                    $room = $facility->kamar;
                    if ($next === 'selesai' && $room && in_array($room->status_kamar, ['perbaikan', 'dalam_perbaikan'], true)
                        && ! LaporanKerusakan::whereHas('fasilitas', fn ($q) => $q->where('id_kamar', $room->id_kamar))->whereNotIn('status_perbaikan', ['selesai', 'dibatalkan'])->exists()) {
                        $room->update(['status_kamar' => 'tersedia']);
                    }
                }
                app(RepairAssignmentService::class)->retryPending();
            }, 3);
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
    }
}
