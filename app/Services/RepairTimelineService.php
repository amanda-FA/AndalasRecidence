<?php

namespace App\Services;

use App\Models\LaporanKerusakan;
use Illuminate\Support\Facades\Storage;

class RepairTimelineService
{
    private function available(?string $path): bool
    {
        if (! $path || str_contains($path, '..')) {
            return false;
        }
        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return true;
            }
        }

        return str_starts_with($path, 'images/') && is_file(public_path($path));
    }

    public function steps(LaporanKerusakan $report): array
    {
        $report->loadMissing(['riwayatPerbaikans.pengguna', 'penugasanPerbaikans.pengguna']);
        $history = $report->riwayatPerbaikans;
        $assignment = $report->penugasanPerbaikans->firstWhere('aktif', true);
        $start = $history->firstWhere('status_perbaikan', 'dalam_pengerjaan');
        $finish = $history->last(fn ($event) => $event->status_perbaikan === 'selesai');
        $working = $start || in_array($report->status_perbaikan, ['dalam_pengerjaan', 'diproses', 'tertunda', 'selesai'], true);
        $steps = [
            ['key' => 'dibuat', 'title' => 'Laporan Kerusakan Dibuat', 'done' => true, 'time' => $report->tanggal_lapor?->toIso8601String(), 'note' => $report->deskripsi, 'photos' => $this->available($report->foto) ? [['src' => route('repair.initial-photo', $report, false), 'title' => 'Kondisi awal kerusakan']] : []],
            ['key' => 'diterima', 'title' => 'Laporan Diterima', 'done' => (bool) $report->diterima_pada || (bool) $assignment, 'time' => $report->diterima_pada?->toIso8601String(), 'note' => 'Laporan diterima dan disimpan oleh sistem.', 'photos' => []],
            ['key' => 'ditugaskan', 'title' => 'Pekerjaan Didistribusikan', 'done' => (bool) $assignment, 'time' => $assignment?->waktu_penugasan?->toIso8601String(), 'note' => $assignment ? 'Teknisi penanggung jawab: '.$assignment->pengguna?->nama_lengkap : 'Menunggu teknisi yang tersedia.', 'photos' => []],
            ['key' => 'dalam_pengerjaan', 'title' => 'Dalam Proses Pengerjaan', 'done' => (bool) $working, 'time' => $start?->waktu_perubahan?->toIso8601String(), 'note' => $start?->catatan ?: 'Catatan pengerjaan belum tersedia.', 'photos' => []],
            ['key' => 'selesai', 'title' => 'Selesai Diperbaiki', 'done' => $report->status_perbaikan === 'selesai', 'time' => ($finish?->waktu_perubahan ?? $report->tanggal_selesai)?->toIso8601String(), 'note' => $finish?->catatan ?: 'Catatan penyelesaian belum tersedia.', 'photos' => []],
        ];
        foreach ([3 => 'dalam_pengerjaan', 4 => 'selesai'] as $index => $status) {
            $steps[$index]['photos'] = $history->where('status_perbaikan', $status)->whereNotNull('bukti_perbaikan')
                ->filter(fn ($event) => $this->available($event->bukti_perbaikan) && ! str_ends_with(strtolower($event->bukti_perbaikan), '.pdf'))
                ->map(fn ($event) => ['src' => route('repair.evidence', [$report, $event->id_riwayat], false), 'title' => $steps[$index]['title']])->values()->all();
        }

        return $steps;
    }
}
