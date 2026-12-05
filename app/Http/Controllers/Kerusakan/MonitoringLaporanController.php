<?php

namespace App\Http\Controllers\Kerusakan;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Teknisi\TeknisiKerusakanController;
use App\Models\Gedung;
use App\Models\LaporanKerusakan;
use App\Services\RepairTimelineService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonitoringLaporanController extends Controller
{
    /**
     * Menampilkan dashboard pemantauan laporan kerusakan fasilitas untuk Pimpinan (Read-Only).
     */
    public function index(Request $request): View
    {
        $gedungs = Gedung::orderBy('nama_gedung')->get();

        $filters = [
            'status' => (string) $request->query('status', 'semua'),
            'gedung_id' => (string) $request->query('gedung_id', 'semua'),
            'periode' => (string) $request->query('periode', 'semua'),
            'search' => trim((string) $request->query('search', '')),
        ];

        $query = LaporanKerusakan::with([
            'pengguna.client',
            'fasilitas.kamar.gedung',
            'fasilitas.gedung',
            'penugasanPerbaikans' => fn ($q) => $q->orderByDesc('id_perbaikan'),
            'penugasanPerbaikans.pengguna',
            'riwayatPerbaikans.pengguna',
        ]);

        // Filter periode pelaporan
        $now = Carbon::now('Asia/Jakarta');
        if ($filters['periode'] === 'hari_ini') {
            $query->whereDate('tanggal_lapor', $now->toDateString());
        } elseif ($filters['periode'] === '7_hari') {
            $query->whereDate('tanggal_lapor', '>=', $now->copy()->subDays(6)->toDateString());
        } elseif ($filters['periode'] === '30_hari') {
            $query->whereDate('tanggal_lapor', '>=', $now->copy()->subDays(29)->toDateString());
        } elseif ($filters['periode'] === 'bulan_ini') {
            $query->whereYear('tanggal_lapor', $now->year)->whereMonth('tanggal_lapor', $now->month);
        }

        // Filter gedung
        if ($filters['gedung_id'] !== 'semua' && is_numeric($filters['gedung_id'])) {
            $gedungId = (int) $filters['gedung_id'];
            $query->whereHas('fasilitas', function (Builder $fq) use ($gedungId) {
                $fq->where('id_gedung', $gedungId)
                    ->orWhereHas('kamar', fn (Builder $kq) => $kq->where('id_gedung', $gedungId));
            });
        }

        // Filter status
        if ($filters['status'] !== 'semua') {
            $normalizedFilter = $this->normalizePimpinanStatus($filters['status']);
            if ($normalizedFilter === 'dalam_pengerjaan') {
                $query->whereIn('status_perbaikan', ['dalam_pengerjaan', 'diproses', 'ditugaskan']);
            } elseif ($normalizedFilter === 'diajukan') {
                $query->whereIn('status_perbaikan', ['diajukan', 'menunggu', 'menunggu_distribusi']);
            } else {
                $query->where('status_perbaikan', $normalizedFilter);
            }
        }

        // Filter kata kunci pencarian
        if ($filters['search'] !== '') {
            $term = '%'.$filters['search'].'%';
            $numericId = preg_replace('/\D+/', '', $filters['search']);

            $query->where(function (Builder $q) use ($term, $numericId) {
                $q->where('deskripsi', 'like', $term)
                    ->orWhereHas('fasilitas', fn (Builder $fq) => $fq->where('nama_fasilitas', 'like', $term))
                    ->orWhereHas('pengguna', fn (Builder $pq) => $pq->where('nama_lengkap', 'like', $term))
                    ->orWhereHas('fasilitas.gedung', fn (Builder $gq) => $gq->where('nama_gedung', 'like', $term))
                    ->orWhereHas('fasilitas.kamar.gedung', fn (Builder $gkq) => $gkq->where('nama_gedung', 'like', $term));

                if ($numericId !== '') {
                    $q->orWhere('id_laporan', (int) $numericId);
                }
            });
        }

        $dbReports = $query->orderByDesc('tanggal_lapor')->orderByDesc('id_laporan')->get();

        $reports = $dbReports->map(fn (LaporanKerusakan $report) => $this->formatMonitoringReport($report));

        // Metrik Eksekutif dihitung murni dari data basis data
        $total = $reports->count();
        $selesai = $reports->where('status_perbaikan', 'selesai')->count();
        $dalamPengerjaan = $reports->where('status_perbaikan', 'dalam_pengerjaan')->count();
        $tertunda = $reports->where('status_perbaikan', 'tertunda')->count();
        $menunggu = $reports->where('status_perbaikan', 'diajukan')->count();
        $persenSelesai = $total > 0 ? round(($selesai / $total) * 100, 1) : 0.0;

        $kpi = [
            'total_laporan' => $total,
            'selesai' => $selesai,
            'dalam_pengerjaan' => $dalamPengerjaan,
            'tertunda' => $tertunda,
            'menunggu' => $menunggu,
            'persen_selesai' => $persenSelesai,
        ];

        // Rekapitulasi per Gedung berdasarkan relasi kunci asing id_gedung
        $rekapGedung = $gedungs->map(function (Gedung $g) use ($reports) {
            $buildingReports = $reports->where('gedung_id', $g->id_gedung);
            $bTotal = $buildingReports->count();
            $bSelesai = $buildingReports->where('status_perbaikan', 'selesai')->count();
            $bProses = $buildingReports->whereIn('status_perbaikan', ['dalam_pengerjaan', 'tertunda', 'diajukan'])->count();
            $bRate = $bTotal > 0 ? round(($bSelesai / $bTotal) * 100, 1) : 0;

            return [
                'id_gedung' => $g->id_gedung,
                'nama_gedung' => $g->nama_gedung,
                'total' => $bTotal,
                'selesai' => $bSelesai,
                'dalam_proses' => $bProses,
                'tingkat_selesai' => $bRate,
            ];
        });

        return view('pimpinan.monitoring-laporan', [
            'reports' => $reports,
            'gedungs' => $gedungs,
            'kpi' => $kpi,
            'rekapGedung' => $rekapGedung,
            'filters' => $filters,
        ]);
    }

    /**
     * Detail JSON satu laporan untuk kebutuhan API/pemeriksaan Pimpinan.
     */
    public function show(Request $request, int $laporan): JsonResponse
    {
        $report = LaporanKerusakan::with([
            'pengguna.client',
            'fasilitas.kamar.gedung',
            'fasilitas.gedung',
            'penugasanPerbaikans' => fn ($q) => $q->orderByDesc('id_perbaikan'),
            'penugasanPerbaikans.pengguna',
            'riwayatPerbaikans.pengguna',
        ])->findOrFail($laporan);

        return response()->json([
            'success' => true,
            'data' => $this->formatMonitoringReport($report),
        ]);
    }

    /**
     * Mengalirkan foto kondisi awal laporan kerusakan bagi Pimpinan (Read-Only).
     */
    public function photo(int $laporan): StreamedResponse
    {
        $report = LaporanKerusakan::findOrFail($laporan);
        [$disk, $cleanPath] = $this->resolveStorageLocation($report->foto);
        abort_unless($disk && $cleanPath, 404);

        return $this->streamCleanFile($disk, $cleanPath);
    }

    /**
     * Mengalirkan berkas bukti perbaikan teknisi bagi Pimpinan (Read-Only).
     */
    public function buktiPhoto(int $laporan): StreamedResponse
    {
        $report = LaporanKerusakan::with([
            'penugasanPerbaikans' => fn ($q) => $q->orderByDesc('id_perbaikan'),
            'riwayatPerbaikans',
        ])->findOrFail($laporan);

        $penugasan = $report->penugasanPerbaikans->firstWhere('aktif', true);
        $buktiPath = $penugasan?->bukti_perbaikan
            ?? $report->riwayatPerbaikans->whereNotNull('bukti_perbaikan')->last()?->bukti_perbaikan;

        [$disk, $cleanPath] = $this->resolveStorageLocation($buktiPath);
        abort_unless($disk && $cleanPath, 404);

        return $this->streamCleanFile($disk, $cleanPath);
    }

    private function streamCleanFile(string $disk, string $cleanPath): StreamedResponse
    {
        $mimeType = Storage::disk($disk)->mimeType($cleanPath) ?: 'application/octet-stream';
        $size = Storage::disk($disk)->size($cleanPath);
        $filename = basename($cleanPath);

        return response()->stream(function () use ($disk, $cleanPath) {
            if (! app()->runningUnitTests() && ob_get_level() > 0 && ob_get_length() > 0) {
                ob_clean();
            }

            $stream = Storage::disk($disk)->readStream($cleanPath);
            if (is_resource($stream)) {
                fpassthru($stream);
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $mimeType,
            'Content-Length' => $size,
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function normalizePimpinanStatus(string $raw): string
    {
        return match (strtolower(trim($raw))) {
            'diajukan', 'menunggu', 'menunggu_distribusi' => 'diajukan',
            'dalam_pengerjaan', 'diproses', 'ditugaskan' => 'dalam_pengerjaan',
            'tertunda' => 'tertunda',
            'selesai' => 'selesai',
            default => strtolower(trim($raw)),
        };
    }

    private function resolveStorageLocation(?string $path): array
    {
        if (! $path) {
            return [null, null];
        }

        $candidates = [$path];
        if (str_starts_with($path, 'storage/')) {
            $candidates[] = substr($path, strlen('storage/'));
        }

        foreach ($candidates as $candidate) {
            foreach (['local', 'public'] as $disk) {
                if (Storage::disk($disk)->exists($candidate)) {
                    return [$disk, $candidate];
                }
            }
        }

        return [null, null];
    }

    private function formatMonitoringReport(LaporanKerusakan $report): array
    {
        $fasilitas = $report->fasilitas;
        $kamar = $fasilitas?->kamar;
        $gedung = $fasilitas?->gedung ?? $kamar?->gedung;
        $pelapor = $report->pengguna;
        $penugasan = $report->penugasanPerbaikans->firstWhere('aktif', true);
        $riwayats = $report->riwayatPerbaikans ?? collect();
        $tanggal = $report->tanggal_lapor ? Carbon::parse($report->tanggal_lapor) : Carbon::now();

        $statusNormalized = $this->normalizePimpinanStatus($report->status_perbaikan);

        $statusLabel = match ($statusNormalized) {
            'diajukan' => 'Menunggu',
            'dalam_pengerjaan' => 'Dalam Pengerjaan',
            'tertunda' => 'Tertunda',
            'selesai' => 'Selesai',
            default => ucfirst($report->status_perbaikan),
        };

        $statusBadge = match ($statusNormalized) {
            'diajukan' => 'bg-surface-container text-secondary',
            'dalam_pengerjaan' => 'bg-[#fff3df] text-[#99620a]',
            'tertunda' => 'bg-error-container text-error',
            'selesai' => 'bg-success-container text-success',
            default => 'bg-surface-container text-on-surface-variant',
        };

        [$urgensi, $slaJam] = TeknisiKerusakanController::classifyUrgencyAndSla($report->deskripsi, $fasilitas?->nama_fasilitas);
        $slaLabel = 'Maks. '.($slaJam >= 24 ? ($slaJam / 24).' Hari ('.$slaJam.' Jam)' : $slaJam.' Jam').' — Urgensi '.$urgensi;

        // Foto kondisi & bukti perbaikan
        $fotoUrl = null;
        if ($report->foto) {
            [$disk] = $this->resolveStorageLocation($report->foto);
            if ($disk) {
                $fotoUrl = route('pimpinan.monitoring-kerusakan.photo', $report->id_laporan, false);
            } elseif (file_exists(public_path($report->foto))) {
                $fotoUrl = asset($report->foto);
            }
        }

        $buktiPath = $penugasan?->bukti_perbaikan
            ?? $riwayats->whereNotNull('bukti_perbaikan')->last()?->bukti_perbaikan;
        $buktiUrl = null;
        $buktiIsPdf = false;
        if ($buktiPath) {
            [$buktiDisk] = $this->resolveStorageLocation($buktiPath);
            $buktiIsPdf = str_ends_with(strtolower($buktiPath), '.pdf');
            if ($buktiDisk) {
                $buktiUrl = route('pimpinan.monitoring-kerusakan.bukti', $report->id_laporan, false);
            } elseif (file_exists(public_path($buktiPath))) {
                $buktiUrl = asset($buktiPath);
            }
        }

        $latestRiwayat = $riwayats->last();
        $catatan = $penugasan?->catatan ?? $latestRiwayat?->catatan;
        $alasanTertunda = $penugasan?->alasan_tertunda ?? $latestRiwayat?->alasan_tertunda;

        $catatanPenanganan = match (true) {
            $statusNormalized === 'tertunda' && filled($alasanTertunda) && filled($catatan) => "Tertunda ({$alasanTertunda}). {$catatan}",
            $statusNormalized === 'tertunda' && filled($alasanTertunda) => "Tertunda: {$alasanTertunda}",
            filled($catatan) => $catatan,
            $statusNormalized === 'selesai' => 'Perbaikan fasilitas telah diselesaikan oleh teknisi.',
            $statusNormalized === 'dalam_pengerjaan' => 'Teknisi sedang melakukan pemeriksaan dan penanganan di lokasi.',
            default => 'Menunggu penugasan dan pemeriksaan awal teknisi.',
        };

        $sukuCadang = filled($alasanTertunda)
            ? $alasanTertunda
            : TeknisiKerusakanController::inferSubcomponent($fasilitas?->nama_fasilitas ?? 'Fasilitas');

        // Linimasa dari riwayat_perbaikan riil di basis data
        $linimasa = [
            [
                'tahap' => 'Laporan Diterima Sistem',
                'waktu' => $tanggal->locale('id')->translatedFormat('d M Y'),
                'status' => 'selesai',
                'keterangan' => 'Dilaporkan oleh '.($pelapor?->nama_lengkap ?? 'Penghuni'),
            ],
        ];

        if ($riwayats->isNotEmpty()) {
            foreach ($riwayats as $rw) {
                $rwNorm = $this->normalizePimpinanStatus($rw->status_perbaikan);
                $rwTitle = match ($rwNorm) {
                    'dalam_pengerjaan' => strtolower($rw->status_perbaikan) === 'ditugaskan' ? 'Penugasan Teknisi' : 'Dalam Pengerjaan',
                    'tertunda' => 'Penanganan Tertunda',
                    'selesai' => 'Selesai Diperbaiki',
                    default => 'Pembaruan Status',
                };
                $rwDot = match ($rwNorm) {
                    'selesai' => 'selesai',
                    'tertunda' => 'tertunda',
                    default => 'proses',
                };
                $detail = array_filter([
                    $rw->pengguna?->nama_lengkap,
                    $rw->alasan_tertunda ? 'Alasan: '.$rw->alasan_tertunda : null,
                    $rw->catatan,
                ]);
                $linimasa[] = [
                    'tahap' => $rwTitle,
                    'waktu' => Carbon::parse($rw->waktu_perubahan)->locale('id')->translatedFormat('d M Y, H:i').' WIB',
                    'status' => $rwDot,
                    'keterangan' => implode(' · ', $detail),
                ];
            }
        } elseif ($penugasan) {
            $linimasa[] = [
                'tahap' => 'Penugasan Teknisi ('.($penugasan->pengguna?->nama_lengkap ?? 'Teknisi').')',
                'waktu' => $penugasan->waktu_penugasan
                    ? Carbon::parse($penugasan->waktu_penugasan)->locale('id')->translatedFormat('d M Y, H:i').' WIB'
                    : $tanggal->locale('id')->translatedFormat('d M Y'),
                'status' => $statusNormalized === 'selesai' ? 'selesai' : ($statusNormalized === 'tertunda' ? 'tertunda' : 'proses'),
                'keterangan' => $catatanPenanganan,
            ];
            if ($statusNormalized === 'selesai' && $report->tanggal_selesai) {
                $linimasa[] = [
                    'tahap' => 'Perbaikan Selesai',
                    'waktu' => Carbon::parse($report->tanggal_selesai)->locale('id')->translatedFormat('d M Y'),
                    'status' => 'selesai',
                    'keterangan' => 'Status tiket ditutup sebagai selesai.',
                ];
            }
        } else {
            $linimasa[] = [
                'tahap' => 'Menunggu Penanganan Teknisi',
                'waktu' => 'Belum ditugaskan',
                'status' => 'menunggu',
                'keterangan' => 'Laporan berada dalam antrean penanganan.',
            ];
        }

        return [
            'id_laporan' => $report->id_laporan,
            'stages' => app(RepairTimelineService::class)->steps($report),
            'nomor_tiket' => 'TKT-'.$tanggal->format('Y').'-'.str_pad((string) $report->id_laporan, 4, '0', STR_PAD_LEFT),
            'tanggal_lapor_raw' => $tanggal->toDateString(),
            'tanggal_lapor' => $tanggal->locale('id')->translatedFormat('d M Y'),
            'tanggal_selesai' => $report->tanggal_selesai
                ? Carbon::parse($report->tanggal_selesai)->locale('id')->translatedFormat('d M Y')
                : '—',
            'fasilitas_nama' => $fasilitas?->nama_fasilitas ?? 'Fasilitas Asrama',
            'deskripsi' => $report->deskripsi,
            'gedung_id' => $gedung?->id_gedung,
            'gedung_nama' => $gedung?->nama_gedung ?? 'Gedung Asrama',
            'kamar_nomor' => $kamar ? 'Kamar '.$kamar->nomor_kamar : 'Fasilitas Bersama',
            'pelapor_nama' => $pelapor?->nama_lengkap ?? 'Penghuni Asrama',
            'kontak_pelapor' => $pelapor?->no_hp ?? '-',
            'teknisi_nama' => $penugasan?->pengguna?->nama_lengkap ?? 'Belum Ditugaskan',
            'status_perbaikan' => $statusNormalized,
            'status_label' => $statusLabel,
            'status_badge' => $statusBadge,
            'urgensi' => $urgensi,
            'sla_target' => $slaLabel,
            'catatan_penanganan' => $catatanPenanganan,
            'kebutuhan_suku_cadang' => $sukuCadang,
            'foto' => $fotoUrl,
            'bukti_perbaikan_url' => $buktiUrl,
            'bukti_is_pdf' => $buktiIsPdf,
            'linimasa' => $linimasa,
        ];
    }
}
