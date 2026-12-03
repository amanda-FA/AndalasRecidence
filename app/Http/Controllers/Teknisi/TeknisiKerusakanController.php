<?php

namespace App\Http\Controllers\Teknisi;

use App\Http\Controllers\Controller;
use App\Models\Gedung;
use App\Models\LaporanKerusakan;
use App\Models\PenugasanPerbaikan;
use App\Models\RiwayatPerbaikan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class TeknisiKerusakanController extends Controller
{
    /**
     * Menampilkan daftar laporan kerusakan fasilitas sesuai penugasan & hak akses Teknisi.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $gedungs = Gedung::orderBy('nama_gedung')->get();

        $allAccessibleModels = $this->accessibleReportsQuery($user)
            ->orderByDesc('tanggal_lapor')
            ->orderByDesc('id_laporan')
            ->get();

        $allFormatted = $allAccessibleModels->map(fn (LaporanKerusakan $report) => $this->formatReportData($report, $user));

        // Metrik KPI dihitung langsung dari seluruh laporan yang dapat diakses Teknisi
        $kpi = [
            'total_ditangani' => $allFormatted->count(),
            'menunggu' => $allFormatted->whereIn('status_perbaikan', ['diajukan', 'ditugaskan'])->count(),
            'dalam_pengerjaan' => $allFormatted->where('status_perbaikan', 'dalam_pengerjaan')->count(),
            'tertunda' => $allFormatted->where('status_perbaikan', 'tertunda')->count(),
            'selesai' => $allFormatted->where('status_perbaikan', 'selesai')->count(),
            'butuh_tindakan_cepat' => $allFormatted
                ->whereIn('urgensi', ['Darurat', 'Tinggi'])
                ->where('status_perbaikan', '!==', 'selesai')
                ->count(),
        ];

        // Terapkan filter opsional dari query string
        $reports = $allFormatted;

        if ($request->filled('status') && $request->query('status') !== 'semua') {
            $statusFilter = $this->normalizeStatus((string) $request->query('status'));
            $reports = $reports->where('status_perbaikan', $statusFilter)->values();
        }

        if ($request->filled('gedung_id') && $request->query('gedung_id') !== 'semua') {
            $gedungFilter = (string) $request->query('gedung_id');
            $reports = $reports->filter(function (array $item) use ($gedungFilter) {
                return (string) ($item['gedung_id'] ?? '') === $gedungFilter
                    || mb_strtolower($item['gedung_nama']) === mb_strtolower($gedungFilter);
            })->values();
        }

        if ($request->filled('urgensi') && $request->query('urgensi') !== 'semua') {
            $urgensiFilter = (string) $request->query('urgensi');
            $reports = $reports->where('urgensi', $urgensiFilter)->values();
        }

        if ($request->filled('q')) {
            $keyword = mb_strtolower(trim((string) $request->query('q')));
            $reports = $reports->filter(function (array $item) use ($keyword) {
                $haystack = mb_strtolower(implode(' ', [
                    $item['nomor_tiket'],
                    $item['fasilitas_nama'],
                    $item['deskripsi'],
                    $item['gedung_nama'],
                    $item['kamar_nomor'],
                    $item['pelapor_nama'],
                ]));

                return str_contains($haystack, $keyword);
            })->values();
        }

        return view('teknisi.kerusakan.index', [
            'reports' => $reports,
            'gedungs' => $gedungs,
            'kpi' => $kpi,
            'teknisi' => $user,
        ]);
    }

    /**
     * Mengambil data detail satu laporan kerusakan dari basis data.
     */
    public function show(Request $request, int $laporan): JsonResponse|RedirectResponse
    {
        $report = $this->accessibleReportsQuery($request->user())->findOrFail($laporan);
        $formatted = $this->formatReportData($report, $request->user());

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'data' => $formatted,
            ]);
        }

        return redirect()->route('teknisi.kerusakan.index');
    }

    /**
     * Menampilkan formulir Ubah Status Perbaikan untuk laporan yang dipilih.
     */
    public function editStatus(Request $request, int $laporan): View|RedirectResponse
    {
        $report = $this->accessibleReportsQuery($request->user())->findOrFail($laporan);

        if (in_array(strtolower($report->status_perbaikan), ['selesai', 'dibatalkan'], true)) {
            return redirect()
                ->route('teknisi.kerusakan.index')
                ->with('error', 'Laporan kerusakan ini sudah berstatus Selesai sehingga statusnya tidak dapat diubah kembali.');
        }

        $formatted = $this->formatReportData($report, $request->user());

        return view('teknisi.kerusakan.edit-status', [
            'report' => $formatted,
            'teknisi' => $request->user(),
        ]);
    }

    /**
     * Memvalidasi dan menyimpan pembaruan status perbaikan, catatan, serta bukti perbaikan ke basis data.
     */
    public function updateStatus(Request $request, int $laporan): RedirectResponse
    {
        $validated = $request->validate([
            'status_perbaikan' => ['required', 'string', 'in:diajukan,menunggu,ditugaskan,dalam_pengerjaan,diproses,tertunda,selesai'],
            'alasan_tertunda' => ['nullable', 'string', 'max:500', 'required_if:status_perbaikan,tertunda'],
            'catatan' => ['nullable', 'string', 'max:2000'],
            'bukti_perbaikan' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ], [
            'status_perbaikan.required' => 'Pilih status perbaikan terbaru terlebih dahulu.',
            'status_perbaikan.in' => 'Status perbaikan yang dipilih tidak valid.',
            'alasan_tertunda.required_if' => 'Alasan penundaan wajib diisi jika status perbaikan dipilih Tertunda.',
            'alasan_tertunda.max' => 'Alasan penundaan maksimal 500 karakter.',
            'catatan.max' => 'Catatan pekerjaan maksimal 2000 karakter.',
            'bukti_perbaikan.max' => 'Ukuran berkas bukti perbaikan maksimal 5 MB.',
            'bukti_perbaikan.mimes' => 'Format berkas bukti perbaikan harus JPG, PNG, atau PDF.',
        ]);

        $user = $request->user();
        $accessibleCheck = $this->accessibleReportsQuery($user)->whereKey($laporan)->exists();
        abort_unless($accessibleCheck, 404);

        $storedBuktiPath = null;

        try {
            $result = DB::transaction(function () use ($request, $validated, $laporan, $user, &$storedBuktiPath) {
                $report = LaporanKerusakan::with('fasilitas.kamar')->lockForUpdate()->findOrFail($laporan);

                if (in_array(strtolower($report->status_perbaikan), ['selesai', 'dibatalkan'], true)) {
                    return ['rejected' => true, 'report' => $report];
                }

                $newStatus = $this->normalizeStatus($validated['status_perbaikan']);
                $catatan = isset($validated['catatan']) && trim($validated['catatan']) !== ''
                    ? trim($validated['catatan'])
                    : null;
                $alasanTertunda = $newStatus === 'tertunda' && isset($validated['alasan_tertunda']) && trim($validated['alasan_tertunda']) !== ''
                    ? trim($validated['alasan_tertunda'])
                    : null;

                if ($request->hasFile('bukti_perbaikan')) {
                    $storedBuktiPath = $request->file('bukti_perbaikan')->store('bukti-perbaikan', 'local');
                }

                $now = Carbon::now('Asia/Jakarta');

                $report->status_perbaikan = $newStatus;
                $report->tanggal_selesai = $newStatus === 'selesai'
                    ? $now->toDateString()
                    : null;
                $report->save();

                // Sinkronkan kondisi fasilitas fisik & status kamar (integrasi dengan modul Kamar & GO)
                if ($report->fasilitas) {
                    if ($newStatus === 'selesai') {
                        $stillOpenForFacility = LaporanKerusakan::where('id_fasilitas', $report->id_fasilitas)
                            ->where('id_laporan', '!=', $report->id_laporan)
                            ->whereNotIn('status_perbaikan', ['selesai', 'dibatalkan'])
                            ->exists();

                        if (! $stillOpenForFacility) {
                            $report->fasilitas->kondisi = 'Baik';
                            $report->fasilitas->save();
                        }

                        $kamar = $report->fasilitas->kamar;
                        if ($kamar && in_array($kamar->status_kamar, ['perbaikan', 'dalam_perbaikan'], true)) {
                            $stillOpenInRoom = LaporanKerusakan::whereHas('fasilitas', fn (Builder $fq) => $fq->where('id_kamar', $kamar->id_kamar))
                                ->whereNotIn('status_perbaikan', ['selesai', 'dibatalkan'])
                                ->exists();

                            if (! $stillOpenInRoom) {
                                $kamar->status_kamar = 'tersedia';
                                $kamar->save();
                            }
                        }
                    } elseif (in_array($newStatus, ['dalam_pengerjaan', 'tertunda'], true)) {
                        $report->fasilitas->kondisi = 'Dalam Perbaikan';
                        $report->fasilitas->save();
                    }
                }

                // Catat/perbarui penugasan perbaikan untuk teknisi ini
                $penugasan = PenugasanPerbaikan::where('id_laporan', $report->id_laporan)
                    ->orderByDesc('id_perbaikan')
                    ->first();

                if (! $penugasan) {
                    $penugasan = new PenugasanPerbaikan([
                        'id_laporan' => $report->id_laporan,
                        'waktu_penugasan' => $now,
                    ]);
                }

                $penugasan->id_pengguna = $user->id_pengguna;
                if ($catatan !== null) {
                    $penugasan->catatan = $catatan;
                }
                $penugasan->alasan_tertunda = $alasanTertunda;
                if ($storedBuktiPath !== null) {
                    $penugasan->bukti_perbaikan = $storedBuktiPath;
                }
                $penugasan->waktu_penugasan = $penugasan->waktu_penugasan ?? $now;
                $penugasan->waktu_perubahan = $now;
                $penugasan->save();

                // Simpan entri ke riwayat_perbaikan sesuai Sequence Diagram 3.38
                RiwayatPerbaikan::create([
                    'id_laporan' => $report->id_laporan,
                    'id_pengguna' => $user->id_pengguna,
                    'status_perbaikan' => $newStatus,
                    'catatan' => $catatan,
                    'alasan_tertunda' => $alasanTertunda,
                    'bukti_perbaikan' => $storedBuktiPath,
                    'waktu_perubahan' => $now,
                ]);

                return ['rejected' => false, 'report' => $report];
            });
        } catch (Throwable $e) {
            if ($storedBuktiPath) {
                Storage::disk('local')->delete($storedBuktiPath);
            }
            throw $e;
        }

        if ($result['rejected']) {
            return redirect()
                ->route('teknisi.kerusakan.index')
                ->with('error', 'Laporan kerusakan sudah berstatus Selesai sehingga perubahan status ditolak.');
        }

        $report = $result['report'];
        $nomorTiket = $this->formatTicketCode($report);

        return redirect()
            ->route('teknisi.kerusakan.index')
            ->with('success', "Status perbaikan tiket {$nomorTiket} berhasil diperbarui.");
    }

    /**
     * Menampilkan halaman cetak resmi Surat Perintah Kerja (SPK) untuk tiket.
     */
    public function cetakPk(Request $request, int $laporan): View
    {
        $report = $this->accessibleReportsQuery($request->user())->findOrFail($laporan);
        $formatted = $this->formatReportData($report, $request->user());
        $tanggalLapor = $report->tanggal_lapor ? Carbon::parse($report->tanggal_lapor) : Carbon::now();

        return view('teknisi.kerusakan.print-pk', [
            'report' => $formatted,
            'teknisi' => $request->user(),
            'nomor_spk' => 'SPK/TKN/' . $tanggalLapor->format('Ym') . '/' . str_pad((string) $report->id_laporan, 4, '0', STR_PAD_LEFT),
        ]);
    }

    /**
     * Mengalirkan berkas foto kondisi awal kerusakan bagi Teknisi yang berwenang.
     */
    public function photo(Request $request, int $laporan): StreamedResponse
    {
        $report = $this->accessibleReportsQuery($request->user())->findOrFail($laporan);
        [$disk, $cleanPath] = $this->resolveStorageLocation($report->foto);
        abort_unless($disk && $cleanPath, 404);

        return $this->streamCleanFile($disk, $cleanPath);
    }

    /**
     * Mengalirkan berkas bukti perbaikan yang diunggah Teknisi.
     */
    public function buktiPhoto(Request $request, int $laporan): StreamedResponse
    {
        $report = $this->accessibleReportsQuery($request->user())->findOrFail($laporan);
        $penugasan = $report->penugasanPerbaikans->first();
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
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Query laporan kerusakan yang ditugaskan kepada Teknisi ini atau belum memiliki penugasan.
     */
    private function accessibleReportsQuery($user): Builder
    {
        $userId = $user?->getAuthIdentifier();

        return LaporanKerusakan::with([
            'pengguna.client',
            'pengguna.role',
            'fasilitas.kamar.gedung',
            'fasilitas.gedung',
            'penugasanPerbaikans' => fn ($q) => $q->orderByDesc('id_perbaikan'),
            'penugasanPerbaikans.pengguna',
            'riwayatPerbaikans.pengguna',
        ])->where(function (Builder $query) use ($userId) {
            $query->whereDoesntHave('penugasanPerbaikans');
            if ($userId) {
                $query->orWhereHas('penugasanPerbaikans', fn (Builder $sub) => $sub->where('id_pengguna', $userId));
            }
        });
    }

    /**
     * Normalisasi nilai status perbaikan ke kode baku basis data.
     */
    private function normalizeStatus(string $raw): string
    {
        return match (strtolower(trim($raw))) {
            'diajukan', 'menunggu' => 'diajukan',
            'ditugaskan' => 'ditugaskan',
            'dalam_pengerjaan', 'diproses' => 'dalam_pengerjaan',
            'tertunda' => 'tertunda',
            'selesai' => 'selesai',
            default => strtolower(trim($raw)),
        };
    }

    /**
     * Format kode tiket resmi berdasarkan tahun pelaporan dan ID.
     */
    private function formatTicketCode(LaporanKerusakan $report): string
    {
        $year = $report->tanggal_lapor ? Carbon::parse($report->tanggal_lapor)->format('Y') : date('Y');

        return 'TKT-' . $year . '-' . str_pad((string) $report->id_laporan, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Menentukan disk penyimpanan dan path bersih suatu berkas.
     */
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

    /**
     * Memetakan model LaporanKerusakan beserta relasinya menjadi struktur terpadu untuk view Teknisi.
     */
    public function formatReportData(LaporanKerusakan $report, $currentUser = null): array
    {
        $fasilitas = $report->fasilitas;
        $kamar = $fasilitas?->kamar;
        $gedung = $fasilitas?->gedung ?? $kamar?->gedung;
        $pelapor = $report->pengguna;
        $clientProfile = $pelapor?->client;
        $penugasan = $report->penugasanPerbaikans->first();
        $riwayats = $report->riwayatPerbaikans ?? collect();

        [$urgensi, $slaJam, $urgensiColor] = self::classifyUrgencyAndSla($report->deskripsi, $fasilitas?->nama_fasilitas);

        $namaFasilitas = $fasilitas?->nama_fasilitas ?? 'Fasilitas Asrama';
        $kategoriFasilitas = $kamar ? 'Fasilitas Kamar' : 'Fasilitas Bersama';
        $subkomponen = self::inferSubcomponent($namaFasilitas);

        $lokasiGedung = $gedung?->nama_gedung ?? 'Gedung Asrama';
        $lokasiKamar = $kamar ? 'Kamar ' . $kamar->nomor_kamar : 'Fasilitas Bersama';
        $lantai = $kamar?->lantai ?? 1;

        // URL Foto Kondisi Awal
        $fotoUrl = null;
        if ($report->foto) {
            [$disk] = $this->resolveStorageLocation($report->foto);
            if ($disk) {
                $fotoUrl = route('teknisi.kerusakan.photo', $report->id_laporan, false);
            } elseif (file_exists(public_path($report->foto))) {
                $fotoUrl = asset($report->foto);
            }
        }

        // URL Bukti Perbaikan Teknisi
        $buktiPath = $penugasan?->bukti_perbaikan
            ?? $riwayats->whereNotNull('bukti_perbaikan')->last()?->bukti_perbaikan;
        $buktiUrl = null;
        $buktiIsPdf = false;
        if ($buktiPath) {
            [$buktiDisk] = $this->resolveStorageLocation($buktiPath);
            $buktiIsPdf = str_ends_with(strtolower($buktiPath), '.pdf');
            if ($buktiDisk) {
                $buktiUrl = route('teknisi.kerusakan.bukti', $report->id_laporan, false);
            } elseif (file_exists(public_path($buktiPath))) {
                $buktiUrl = asset($buktiPath);
            }
        }

        $statusNormalized = $this->normalizeStatus($report->status_perbaikan);
        $statusBadge = match ($statusNormalized) {
            'diajukan' => ['label' => 'Menunggu Penanganan', 'class' => 'bg-surface-container-low text-secondary border border-outline-variant/30', 'icon' => 'hourglass_empty', 'step' => 1],
            'ditugaskan' => ['label' => 'Ditugaskan ke Teknisi', 'class' => 'bg-primary-fixed text-on-primary-fixed-variant border border-primary/20', 'icon' => 'assignment_ind', 'step' => 2],
            'dalam_pengerjaan' => ['label' => 'Dalam Pengerjaan', 'class' => 'bg-[#fff3df] text-[#99620a] border border-[#df9b2e]/30', 'icon' => 'build', 'step' => 3],
            'tertunda' => ['label' => 'Tertunda', 'class' => 'bg-[#ffdad6] text-[#ba1a1a] border border-error/30', 'icon' => 'pending', 'step' => 3],
            'selesai' => ['label' => 'Selesai Diperbaiki', 'class' => 'bg-success-container text-success border border-success/30', 'icon' => 'task_alt', 'step' => 4],
            default => ['label' => ucfirst($report->status_perbaikan), 'class' => 'bg-surface-container-low text-on-surface-variant', 'icon' => 'info', 'step' => 1],
        };

        $tanggalLapor = $report->tanggal_lapor ? Carbon::parse($report->tanggal_lapor) : Carbon::now();
        $waktuAcuan = $penugasan?->waktu_penugasan
            ? Carbon::parse($penugasan->waktu_penugasan)
            : $tanggalLapor->copy()->setTime(8, 0);
        $slaDeadline = $waktuAcuan->copy()->addHours($slaJam);
        $isOverdue = Carbon::now('Asia/Jakarta')->greaterThan($slaDeadline) && $statusNormalized !== 'selesai';

        $latestRiwayat = $riwayats->last();
        $catatanDisposisiGo = null;
        if (preg_match('/\[Catatan (?:Disposisi|Alat\/Part):\s*([^\]]+)\]/i', $report->deskripsi ?? '', $mDisp)) {
            $catatanDisposisiGo = 'Catatan Disposisi GO: ' . trim($mDisp[1]);
        }

        $catatanTeknisi = $penugasan?->catatan
            ?? $latestRiwayat?->catatan
            ?? $catatanDisposisiGo
            ?? '';
        $alasanTertunda = $penugasan?->alasan_tertunda
            ?? $latestRiwayat?->alasan_tertunda
            ?? '';

        $rolePelapor = $pelapor?->role?->nama_role;
        $pelaporIdentitas = match (true) {
            filled($clientProfile?->nomor_identitas) => 'NIM/ID: ' . $clientProfile->nomor_identitas,
            $rolePelapor === 'GO' => 'Petugas GO (Inspeksi Kamar)',
            filled($rolePelapor) => $rolePelapor,
            default => 'Civitas Akademika',
        };
        $pelaporJurusan = match (true) {
            filled($clientProfile?->pekerjaan) => $clientProfile->pekerjaan,
            $rolePelapor === 'GO' => 'General Officer Asrama',
            default => 'Penghuni Asrama',
        };

        // Bangun linimasa nyata dari riwayat_perbaikan di basis data
        $linimasa = [
            [
                'tahap' => 'Laporan Diajukan',
                'waktu' => $tanggalLapor->locale('id')->translatedFormat('d M Y'),
                'status' => 'done',
                'keterangan' => 'Dilaporkan oleh ' . ($pelapor?->nama_lengkap ?? 'Penghuni Asrama') . '.',
            ],
        ];

        if ($riwayats->isNotEmpty()) {
            foreach ($riwayats as $rw) {
                $rwLabel = match ($this->normalizeStatus($rw->status_perbaikan)) {
                    'ditugaskan' => 'Ditugaskan ke Teknisi',
                    'dalam_pengerjaan' => 'Dalam Pengerjaan',
                    'tertunda' => 'Tertunda',
                    'selesai' => 'Selesai Diperbaiki',
                    default => 'Pembaruan Status',
                };
                $ketParts = array_filter([
                    $rw->alasan_tertunda ? 'Alasan: ' . $rw->alasan_tertunda : null,
                    $rw->catatan,
                ]);
                $linimasa[] = [
                    'tahap' => $rwLabel,
                    'waktu' => Carbon::parse($rw->waktu_perubahan)->locale('id')->translatedFormat('d M Y, H:i') . ' WIB',
                    'status' => $this->normalizeStatus($rw->status_perbaikan) === 'selesai' ? 'done' : 'current',
                    'keterangan' => ! empty($ketParts)
                        ? implode(' — ', $ketParts)
                        : 'Diperbarui oleh ' . ($rw->pengguna?->nama_lengkap ?? 'Teknisi') . '.',
                ];
            }
        } elseif ($penugasan) {
            $linimasa[] = [
                'tahap' => 'Ditugaskan ke Teknisi',
                'waktu' => ($penugasan->waktu_penugasan ? Carbon::parse($penugasan->waktu_penugasan)->locale('id')->translatedFormat('d M Y, H:i') . ' WIB' : $tanggalLapor->locale('id')->translatedFormat('d M Y')),
                'status' => $statusNormalized === 'selesai' ? 'done' : 'current',
                'keterangan' => 'Ditangani oleh ' . ($penugasan->pengguna?->nama_lengkap ?? 'Teknisi') . '.',
            ];
            if ($statusNormalized === 'selesai' && $report->tanggal_selesai) {
                $linimasa[] = [
                    'tahap' => 'Selesai Diperbaiki',
                    'waktu' => Carbon::parse($report->tanggal_selesai)->locale('id')->translatedFormat('d M Y'),
                    'status' => 'done',
                    'keterangan' => $catatanTeknisi !== '' ? $catatanTeknisi : 'Perbaikan telah diselesaikan.',
                ];
            }
        }

        return [
            'id_laporan' => $report->id_laporan,
            'nomor_tiket' => $this->formatTicketCode($report),
            'tanggal_lapor_raw' => $tanggalLapor->toDateString(),
            'tanggal_lapor' => $tanggalLapor->locale('id')->translatedFormat('d M Y'),
            'waktu_lapor' => $penugasan?->waktu_penugasan
                ? Carbon::parse($penugasan->waktu_penugasan)->format('H:i') . ' WIB'
                : 'Sesuai Tanggal Lapor',
            'tanggal_selesai' => $report->tanggal_selesai
                ? Carbon::parse($report->tanggal_selesai)->locale('id')->translatedFormat('d M Y')
                : '—',
            'judul' => Str::limit($report->deskripsi, 60, '...'),
            'deskripsi' => $report->deskripsi,
            'fasilitas_nama' => $namaFasilitas,
            'kategori_fasilitas' => $kategoriFasilitas,
            'subkomponen' => $subkomponen,
            'gedung_id' => $gedung?->id_gedung,
            'gedung_nama' => $lokasiGedung,
            'lantai' => $lantai,
            'kamar_nomor' => $lokasiKamar,
            'lokasi_lengkap' => $lokasiGedung . ', Lantai ' . $lantai . ' (' . $lokasiKamar . ')',
            'pelapor_nama' => $pelapor?->nama_lengkap ?? 'Penghuni Asrama',
            'pelapor_identitas' => $pelaporIdentitas,
            'pelapor_jurusan' => $pelaporJurusan,
            'pelapor_telepon' => $pelapor?->no_hp ?? '-',
            'fasilitator_nama' => 'Pengelola Gedung Asrama',
            'teknisi_id' => $penugasan?->id_pengguna ?? $currentUser?->id_pengguna,
            'teknisi_nama' => $penugasan?->pengguna?->nama_lengkap ?? ($currentUser?->nama_lengkap ?? 'Belum Ditugaskan'),
            'urgensi' => $urgensi,
            'urgensi_color' => $urgensiColor,
            'sla_jam' => $slaJam,
            'sla_target' => 'Maks. ' . ($slaJam >= 24 ? ($slaJam / 24) . ' Hari (' . $slaJam . ' Jam)' : $slaJam . ' Jam'),
            'sla_deadline' => $slaDeadline->locale('id')->translatedFormat('d M Y, H:i') . ' WIB',
            'is_overdue' => $isOverdue,
            'status_perbaikan' => $statusNormalized,
            'status_badge' => $statusBadge,
            'foto' => $fotoUrl,
            'bukti_perbaikan_url' => $buktiUrl,
            'bukti_is_pdf' => $buktiIsPdf,
            'catatan_teknisi' => $catatanTeknisi,
            'alasan_tertunda' => $alasanTertunda,
            'suku_cadang' => self::inferSpareParts($namaFasilitas, $alasanTertunda, $statusNormalized),
            'linimasa' => $linimasa,
        ];
    }

    /**
     * Klasifikasi tingkat urgensi & batas waktu SLA (jam) berdasarkan tag eksplisit (misal temuan GO) atau deskripsi & fasilitas.
     */
    public static function classifyUrgencyAndSla(?string $deskripsi, ?string $namaFasilitas = null): array
    {
        $rawDeskripsi = $deskripsi ?? '';

        if (preg_match('/\[Urgensi:\s*([A-Z_]+)\]/i', $rawDeskripsi, $mUrg)) {
            $tag = strtolower(trim($mUrg[1]));
            if ($tag === 'darurat') {
                return ['Darurat', 4, 'bg-error-container text-error border-error/20'];
            }
            if (in_array($tag, ['mendesak', 'tinggi'], true)) {
                return ['Tinggi', 24, 'bg-[#ffe4cc] text-[#c25e00] border-[#f5b880]/40'];
            }
            if (in_array($tag, ['reguler', 'sedang'], true)) {
                return ['Sedang', 48, 'bg-[#fff3df] text-[#99620a] border-[#e0c080]/40'];
            }
            if ($tag === 'rendah') {
                return ['Rendah', 72, 'bg-surface-container-low text-secondary border-outline-variant/30'];
            }
        }

        $text = mb_strtolower($rawDeskripsi . ' ' . ($namaFasilitas ?? ''));

        if (Str::contains($text, ['korslet', 'percikan api', 'terbakar', 'bocor besar', 'kebanjiran', 'pipa pecah', 'darurat', 'bahaya', 'hydrant'])) {
            return ['Darurat', 4, 'bg-error-container text-error border-error/20'];
        }

        if (Str::contains($text, ['ac ', 'pendingin', 'pemanas air', 'kunci', 'pintu', 'listrik', 'padam', 'air mati', 'mampet', 'patah', 'bocor'])) {
            return ['Tinggi', 24, 'bg-[#ffe4cc] text-[#c25e00] border-[#f5b880]/40'];
        }

        if (Str::contains($text, ['lampu', 'berkedip', 'redup', 'wastafel', 'wifi', 'lemari', 'kasur'])) {
            return ['Sedang', 48, 'bg-[#fff3df] text-[#99620a] border-[#e0c080]/40'];
        }

        return ['Rendah', 72, 'bg-surface-container-low text-secondary border-outline-variant/30'];
    }

    /**
     * Menentukan komponen teknis terkait berdasarkan jenis fasilitas.
     */
    public static function inferSubcomponent(string $namaFasilitas): string
    {
        $lower = mb_strtolower($namaFasilitas);

        return match (true) {
            str_contains($lower, 'ac') || str_contains($lower, 'pendingin') => 'Unit Indoor, Saluran Drainase & Sistem Refrigerasi',
            str_contains($lower, 'lampu') => 'Fitting, Saklar & Modul Penerangan LED',
            str_contains($lower, 'wastafel') || str_contains($lower, 'kran') || str_contains($lower, 'kamar mandi') || str_contains($lower, 'pemanas') => 'Instalasi Kran, Seal Pipa & Saluran Sanitasi',
            str_contains($lower, 'pintu') || str_contains($lower, 'kunci') || str_contains($lower, 'jendela') => 'Silinder Kunci, Handle & Engsel Penahan',
            str_contains($lower, 'meja') || str_contains($lower, 'kursi') || str_contains($lower, 'lemari') || str_contains($lower, 'kasur') => 'Konstruksi Rangka, Engsel & Baut Pengikat',
            default => 'Komponen Fasilitas Hunian Terkait',
        };
    }

    /**
     * Daftar komponen kerja berdasarkan fasilitas & catatan penundaan.
     */
    public static function inferSpareParts(string $namaFasilitas, string $alasanTertunda, string $status): array
    {
        if ($alasanTertunda !== '') {
            return [
                [
                    'nama' => $alasanTertunda,
                    'qty' => 'Sesuai Kebutuhan',
                    'status' => $status === 'tertunda' ? 'Menunggu Ketersediaan' : 'Terpenuhi',
                ],
            ];
        }

        $sub = self::inferSubcomponent($namaFasilitas);

        return [
            [
                'nama' => $sub,
                'qty' => '1 Paket Pemeriksaan',
                'status' => $status === 'selesai' ? 'Telah Digunakan' : 'Siap Digunakan',
            ],
        ];
    }
}
