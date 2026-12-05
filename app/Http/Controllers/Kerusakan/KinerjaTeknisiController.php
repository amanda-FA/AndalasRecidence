<?php

namespace App\Http\Controllers\Kerusakan;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Teknisi\TeknisiKerusakanController;
use App\Models\LaporanKerusakan;
use App\Models\Pengguna;
use App\Models\PenugasanPerbaikan;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class KinerjaTeknisiController extends Controller
{
    /**
     * Menampilkan dashboard evaluasi kinerja teknisi untuk Pimpinan berdasarkan data riil basis data.
     */
    public function index(Request $request): View
    {
        $filters = [
            'periode' => (string) $request->query('periode', 'semua'),
            'status_beban' => (string) $request->query('status_beban', 'semua'),
            'search' => trim((string) $request->query('search', '')),
        ];

        $periodStart = $this->resolvePeriodStart($filters['periode']);

        $roleTeknisi = Role::where('nama_role', 'Teknisi')->first();
        $dbTeknisi = $roleTeknisi
            ? Pengguna::with([
                'penugasanPerbaikans' => fn ($q) => $q->where('aktif', true)->orderByDesc('id_perbaikan'),
                'penugasanPerbaikans.laporanKerusakan.fasilitas.kamar.gedung',
                'penugasanPerbaikans.laporanKerusakan.fasilitas.gedung',
                'penugasanPerbaikans.laporanKerusakan.riwayatPerbaikans',
            ])
                ->where('id_role', $roleTeknisi->id_role)
                ->where('status_aktif', true)
                ->orderBy('id_pengguna')
                ->get()
            : collect();

        $allMetrics = $dbTeknisi->values()->map(fn (Pengguna $tech, int $idx) => $this->buildTechnicianMetrics($tech, $idx, $periodStart));

        // Hitung KPI agregat tim teknisi secara riil sebelum filter pencarian UI tabel personil
        $totalTeknisi = $allMetrics->count();
        $totalDitangani = (int) $allMetrics->sum('total_tiket');
        $totalDiselesaikan = (int) $allMetrics->sum('selesai');
        $totalTepatWaktu = (int) $allMetrics->sum('tepat_waktu_count');
        $allDurations = $allMetrics->pluck('completed_hours')->flatten(1);

        $rataRataSla = $totalDiselesaikan > 0
            ? round(($totalTepatWaktu / $totalDiselesaikan) * 100, 1)
            : 0.0;

        $rataRataWaktu = $allDurations->isNotEmpty()
            ? $this->formatDurationHours((float) $allDurations->avg())
            : '—';

        $kpi = [
            'total_teknisi' => $totalTeknisi,
            'total_ditangani' => $totalDitangani,
            'total_diselesaikan' => $totalDiselesaikan,
            'rata_rata_sla' => $rataRataSla,
            'rata_rata_waktu' => $rataRataWaktu,
        ];

        // Terapkan filter tabel personil jika diminta
        $teknisiList = $allMetrics;

        if ($filters['status_beban'] !== 'semua') {
            $teknisiList = $teknisiList->where('status_beban_key', $filters['status_beban'])->values();
        }

        if ($filters['search'] !== '') {
            $kw = mb_strtolower($filters['search']);
            $teknisiList = $teknisiList->filter(function (array $t) use ($kw) {
                $haystack = mb_strtolower(implode(' ', [
                    $t['nama_lengkap'],
                    $t['spesialisasi'],
                    $t['wilayah_tugas'],
                    $t['kontak'],
                ]));

                return str_contains($haystack, $kw);
            })->values();
        }

        // Ambil log audit penyelesaian pekerjaan dari basis data
        $completedQuery = LaporanKerusakan::with([
            'fasilitas.kamar.gedung',
            'fasilitas.gedung',
            'penugasanPerbaikans' => fn ($q) => $q->where('aktif', true)->orderByDesc('id_perbaikan'),
            'penugasanPerbaikans.pengguna',
            'riwayatPerbaikans',
        ])->where('status_perbaikan', 'selesai');

        if ($periodStart) {
            $completedQuery->whereDate('tanggal_lapor', '>=', $periodStart->toDateString());
        }

        $riwayatPekerjaan = $completedQuery
            ->orderByDesc('tanggal_selesai')
            ->orderByDesc('id_laporan')
            ->limit(20)
            ->get()
            ->map(function (LaporanKerusakan $rep) {
                $penugasan = $rep->penugasanPerbaikans->first();
                $fasilitas = $rep->fasilitas;
                $kamar = $fasilitas?->kamar;
                $gedung = $fasilitas?->gedung ?? $kamar?->gedung;
                $lokasi = ($gedung?->nama_gedung ?? 'Gedung Asrama').($kamar ? ' - Kamar '.$kamar->nomor_kamar : ' - Fasilitas Bersama');

                [$durationHours, $isOnTime] = $this->evaluateReportDurationAndSla($rep, $penugasan);
                $tanggalLapor = $rep->tanggal_lapor ? Carbon::parse($rep->tanggal_lapor) : Carbon::now();
                $tanggalSelesai = $rep->tanggal_selesai ? Carbon::parse($rep->tanggal_selesai) : $tanggalLapor;

                return [
                    'nomor_tiket' => 'TKT-'.$tanggalLapor->format('Y').'-'.str_pad((string) $rep->id_laporan, 4, '0', STR_PAD_LEFT),
                    'teknisi_nama' => $penugasan?->pengguna?->nama_lengkap ?? 'Teknisi Pemeliharaan',
                    'fasilitas' => $fasilitas?->nama_fasilitas ?? 'Fasilitas Asrama',
                    'lokasi' => $lokasi,
                    'tanggal_selesai' => $tanggalSelesai->locale('id')->translatedFormat('d M Y'),
                    'durasi' => $durationHours === null ? 'Waktu belum tercatat' : $this->formatDurationHours($durationHours),
                    'status_sla' => $durationHours === null ? 'Belum dapat dihitung' : ($isOnTime ? 'Tepat Waktu' : 'Melewati SLA'),
                    'sla_badge' => $isOnTime ? 'bg-success-container text-success' : 'bg-error-container text-error',
                ];
            });

        return view('pimpinan.kinerja-teknisi', [
            'teknisiList' => $teknisiList,
            'kpi' => $kpi,
            'riwayatPekerjaan' => $riwayatPekerjaan,
            'filters' => $filters,
        ]);
    }

    /**
     * Detail JSON kinerja satu personil teknisi.
     */
    public function show(Request $request, int $teknisi): JsonResponse
    {
        $roleTeknisi = Role::where('nama_role', 'Teknisi')->first();
        $tech = Pengguna::with([
            'penugasanPerbaikans' => fn ($q) => $q->where('aktif', true)->orderByDesc('id_perbaikan'),
            'penugasanPerbaikans.laporanKerusakan.fasilitas.kamar.gedung',
            'penugasanPerbaikans.laporanKerusakan.fasilitas.gedung',
            'penugasanPerbaikans.laporanKerusakan.riwayatPerbaikans',
        ])
            ->when($roleTeknisi, fn ($q) => $q->where('id_role', $roleTeknisi->id_role))
            ->findOrFail($teknisi);

        $periodStart = $this->resolvePeriodStart((string) $request->query('periode', 'semua'));

        return response()->json([
            'success' => true,
            'data' => $this->buildTechnicianMetrics($tech, 0, $periodStart),
        ]);
    }

    private function resolvePeriodStart(string $periode): ?Carbon
    {
        $now = Carbon::now('Asia/Jakarta');

        return match ($periode) {
            '7_hari' => $now->copy()->subDays(6)->startOfDay(),
            '30_hari' => $now->copy()->subDays(29)->startOfDay(),
            'bulan_ini' => $now->copy()->startOfMonth(),
            default => null,
        };
    }

    private function buildTechnicianMetrics(Pengguna $tech, int $idx, ?Carbon $periodStart = null): array
    {
        // Ambil penugasan terbaru per laporan agar tidak dihitung ganda bila satu laporan diedit berkali-kali
        $uniqueAssignments = $tech->penugasanPerbaikans
            ->unique('id_laporan')
            ->filter(function (PenugasanPerbaikan $p) use ($periodStart) {
                $rep = $p->laporanKerusakan;
                if (! $rep) {
                    return false;
                }
                if ($periodStart && $rep->tanggal_lapor) {
                    return Carbon::parse($rep->tanggal_lapor)->greaterThanOrEqualTo($periodStart);
                }

                return true;
            })
            ->sortByDesc(fn (PenugasanPerbaikan $p) => $p->laporanKerusakan?->id_laporan ?? 0)
            ->values();

        $total = $uniqueAssignments->count();
        $selesaiCount = 0;
        $tertundaCount = 0;
        $dalamProsesCount = 0;
        $tepatWaktuCount = 0;
        $completedHours = [];
        $riwayatTiket = [];

        foreach ($uniqueAssignments as $assignment) {
            $rep = $assignment->laporanKerusakan;
            $rawStatus = strtolower($rep->status_perbaikan);
            $fasilitas = $rep->fasilitas;
            $kamar = $fasilitas?->kamar;
            $gedung = $fasilitas?->gedung ?? $kamar?->gedung;
            $lokasiStr = ($gedung?->nama_gedung ?? 'Gedung Asrama').($kamar ? ' - Kamar '.$kamar->nomor_kamar : ' - Fasilitas Bersama');
            $tanggalLapor = $rep->tanggal_lapor ? Carbon::parse($rep->tanggal_lapor) : Carbon::now();

            if ($rawStatus === 'selesai') {
                $selesaiCount++;
                [$hours, $isOnTime] = $this->evaluateReportDurationAndSla($rep, $assignment);
                if ($hours !== null) {
                    $completedHours[] = $hours;
                }
                if ($isOnTime) {
                    $tepatWaktuCount++;
                }
                $tanggalSelesaiStr = $rep->tanggal_selesai
                    ? Carbon::parse($rep->tanggal_selesai)->locale('id')->translatedFormat('d M Y')
                    : $tanggalLapor->locale('id')->translatedFormat('d M Y');
                $statusLabel = 'Selesai';
                $badgeClass = 'bg-success-container text-success';
                $durasiStr = $hours === null ? 'Waktu belum tercatat' : $this->formatDurationHours($hours);
            } elseif ($rawStatus === 'dibatalkan') {
                $tanggalSelesaiStr = 'Dibatalkan';
                $statusLabel = 'Dibatalkan';
                $badgeClass = 'bg-surface-container text-on-surface-variant';
                $durasiStr = '-';
            } elseif ($rawStatus === 'tertunda') {
                $tertundaCount++;
                $dalamProsesCount++;
                $tanggalSelesaiStr = 'Tertunda'.($assignment->alasan_tertunda ? ' ('.$assignment->alasan_tertunda.')' : '');
                $statusLabel = 'Tertunda';
                $badgeClass = 'bg-error-container text-error';
                $durasiStr = '—';
            } else {
                $dalamProsesCount++;
                $tanggalSelesaiStr = 'Dalam Pengerjaan';
                $statusLabel = in_array($rawStatus, ['ditugaskan', 'diajukan', 'menunggu', 'menunggu_distribusi'], true) ? 'Menunggu Pengerjaan' : 'Dalam Proses Pengerjaan';
                $badgeClass = in_array($rawStatus, ['diajukan', 'menunggu'], true)
                    ? 'bg-surface-container text-secondary'
                    : 'bg-[#fff3df] text-[#99620a]';
                $durasiStr = '—';
            }

            $riwayatTiket[] = [
                'nomor_tiket' => 'TKT-'.$tanggalLapor->format('Y').'-'.str_pad((string) $rep->id_laporan, 4, '0', STR_PAD_LEFT),
                'jenis_kerusakan' => $fasilitas?->nama_fasilitas ?? 'Fasilitas Asrama',
                'deskripsi' => $rep->deskripsi,
                'lokasi' => $lokasiStr,
                'tanggal_lapor' => $tanggalLapor->locale('id')->translatedFormat('d M Y'),
                'tanggal_selesai' => $tanggalSelesaiStr,
                'durasi' => $durasiStr,
                'status' => $statusLabel,
                'status_badge' => $badgeClass,
            ];
        }

        // Ambil spesialisasi & wilayah tugas dari data penugasan jika tersedia, atau turunkan secara konsisten
        $firstWithMeta = $uniqueAssignments->first(fn (PenugasanPerbaikan $p) => filled($p->spesialisasi) || filled($p->wilayah_tugas));
        $spesialisasi = $firstWithMeta?->spesialisasi ?? 'Belum tercatat';
        $wilayahTugas = $firstWithMeta?->wilayah_tugas ?? 'Belum tercatat';

        $kepatuhanSla = $selesaiCount > 0
            ? round(($tepatWaktuCount / $selesaiCount) * 100, 1)
            : 0.0;

        $rataWaktu = count($completedHours) > 0
            ? $this->formatDurationHours(array_sum($completedHours) / count($completedHours))
            : '—';

        if ($dalamProsesCount >= 3) {
            $statusTugas = 'Beban Tinggi ('.$dalamProsesCount.' Aktif)';
            $statusClass = 'bg-error-container text-error';
            $statusBebanKey = 'bertugas';
        } elseif ($dalamProsesCount > 0) {
            $statusTugas = 'Sedang di Lapangan';
            $statusClass = 'bg-[#fff3df] text-[#99620a]';
            $statusBebanKey = 'bertugas';
        } else {
            $statusTugas = 'Tersedia';
            $statusClass = 'bg-success-container text-success';
            $statusBebanKey = 'tersedia';
        }

        return [
            'id_pengguna' => $tech->id_pengguna,
            'nama_lengkap' => $tech->nama_lengkap,
            'spesialisasi' => $spesialisasi,
            'kontak' => $tech->no_hp ?? '-',
            'wilayah_tugas' => $wilayahTugas,
            'total_tiket' => $total,
            'selesai' => $selesaiCount,
            'tertunda' => $tertundaCount,
            'dalam_proses' => $dalamProsesCount,
            'menunggu_pengerjaan' => $uniqueAssignments->filter(fn ($a) => in_array($a->laporanKerusakan->status_perbaikan, ['ditugaskan', 'diajukan', 'menunggu_distribusi']))->count(),
            'sedang_dikerjakan' => $uniqueAssignments->filter(fn ($a) => in_array($a->laporanKerusakan->status_perbaikan, ['dalam_pengerjaan', 'diproses']))->count(),
            'pekerjaan_aktif' => $uniqueAssignments->filter(fn ($a) => ! in_array($a->laporanKerusakan->status_perbaikan, ['selesai', 'dibatalkan']))->count(),
            'kepatuhan_sla' => $kepatuhanSla,
            'rata_waktu' => $rataWaktu,
            'status_tugas' => $statusTugas,
            'status_beban_key' => $statusBebanKey,
            'status_class' => $statusClass,
            'riwayat_tiket' => $riwayatTiket,
            'tepat_waktu_count' => $tepatWaktuCount,
            'completed_hours' => $completedHours,
        ];
    }

    /**
     * Menghitung durasi penyelesaian (jam) dan kepatuhan terhadap target SLA tiket.
     *
     * @return array{0: float, 1: bool}
     */
    private function evaluateReportDurationAndSla(LaporanKerusakan $rep, ?PenugasanPerbaikan $penugasan): array
    {
        [, $slaJam] = TeknisiKerusakanController::classifyUrgencyAndSla($rep->deskripsi, $rep->fasilitas?->nama_fasilitas);

        $riwayats = $rep->riwayatPerbaikans ?? collect();
        $completedLog = $riwayats->where('status_perbaikan', 'selesai')->last();
        $firstLog = $riwayats->first();

        // Jika terdapat timestamp presisi pada penugasan / riwayat_perbaikan, gunakan selisih jam riil
        $startTime = $penugasan?->waktu_penugasan
            ? Carbon::parse($penugasan->waktu_penugasan)
            : ($firstLog?->waktu_perubahan ? Carbon::parse($firstLog->waktu_perubahan) : null);

        $endTime = $completedLog?->waktu_perubahan
            ? Carbon::parse($completedLog->waktu_perubahan)
            : ($penugasan?->waktu_perubahan ? Carbon::parse($penugasan->waktu_perubahan) : null);

        if ($startTime && $endTime && $endTime->greaterThanOrEqualTo($startTime)) {
            $hours = max(0.0, round($startTime->diffInSeconds($endTime) / 3600, 2));
            $isOnTime = $hours <= $slaJam;

            return [$hours, $isOnTime];
        }

        return [null, false];
    }

    private function formatDurationHours(float $hours): string
    {
        if ($hours < 24) {
            $rounded = round($hours, 1);

            return (fmod($rounded, 1.0) === 0.0 ? (string) (int) $rounded : (string) $rounded).' Jam';
        }

        $days = round($hours / 24, 1);
        $dayText = fmod($days, 1.0) === 0.0 ? (string) (int) $days : (string) $days;

        return $dayText.' Hari ('.(int) round($hours).' Jam)';
    }

    private function inferSpecialization(string $name, Collection $assignments, int $idx): string
    {
        $facilityText = mb_strtolower($assignments->map(fn ($a) => $a->laporanKerusakan?->fasilitas?->nama_fasilitas)->filter()->implode(' '));
        $lowerName = mb_strtolower($name);

        if (str_contains($lowerName, 'hendri') || str_contains($facilityText, 'wastafel') || str_contains($facilityText, 'kran') || str_contains($facilityText, 'pipa')) {
            return 'Sanitasi & Perpipaan (Plumbing)';
        }

        if (str_contains($lowerName, 'agus') || str_contains($facilityText, 'pintu') || str_contains($facilityText, 'kunci') || str_contains($facilityText, 'jendela') || str_contains($facilityText, 'lemari')) {
            return 'Pertukangan, Pintu & Fasilitas Kamar';
        }

        if (str_contains($lowerName, 'budi') || str_contains($facilityText, 'ac') || str_contains($facilityText, 'lampu') || str_contains($facilityText, 'listrik')) {
            return 'Mekanikal & Elektrikal (AC & Kelistrikan)';
        }

        return match ($idx % 3) {
            0 => 'Mekanikal & Elektrikal (AC & Kelistrikan)',
            1 => 'Sanitasi & Perpipaan (Plumbing)',
            default => 'Pertukangan & Pemeliharaan Umum',
        };
    }

    private function inferWorkZone(Collection $assignments, int $idx): string
    {
        $buildings = $assignments
            ->map(function ($a) {
                $fas = $a->laporanKerusakan?->fasilitas;

                return $fas?->gedung?->nama_gedung ?? $fas?->kamar?->gedung?->nama_gedung;
            })
            ->filter()
            ->unique()
            ->values();

        if ($buildings->isNotEmpty()) {
            return $buildings->take(2)->implode(' & ');
        }

        return match ($idx % 3) {
            0 => 'Klaster Asrama Putra',
            1 => 'Klaster Asrama Putri & Fasilitas Bersama',
            default => 'Seluruh Gedung Asrama',
        };
    }
}
