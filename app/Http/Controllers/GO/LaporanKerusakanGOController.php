<?php

namespace App\Http\Controllers\GO;

use App\Http\Controllers\Controller;
use App\Http\Requests\GO\SimpanLaporanKerusakanRequest;
use App\Models\Fasilitas;
use App\Models\Kamar;
use App\Models\LaporanKerusakan;
use App\Services\RepairAssignmentService;
use App\Services\RepairTimelineService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LaporanKerusakanGOController extends Controller
{
    /**
     * Menampilkan daftar tiket laporan kerusakan fasilitas oleh GO.
     */
    public function index(Request $request)
    {
        $statusFilter = $request->query('status', 'semua');

        $query = LaporanKerusakan::with([
            'fasilitas.kamar.gedung',
            'fasilitas.gedung',
            'pengguna',
            'penugasanPerbaikans' => fn ($q) => $q->orderByDesc('id_perbaikan'),
            'penugasanPerbaikans.pengguna',
        ]);

        if ($statusFilter !== 'semua') {
            $query->where('status_perbaikan', $statusFilter);
        }

        $laporans = $query->orderByDesc('tanggal_lapor')->orderByDesc('id_laporan')->get();

        $stats = [
            'total' => LaporanKerusakan::count(),
            'menunggu_disposisi' => LaporanKerusakan::whereIn('status_perbaikan', ['diajukan', 'menunggu_distribusi'])->count(),
            'dalam_perbaikan' => LaporanKerusakan::whereIn('status_perbaikan', ['ditugaskan', 'dalam_pengerjaan', 'tertunda'])->count(),
            'selesai' => LaporanKerusakan::where('status_perbaikan', 'selesai')->count(),
        ];

        $tikets = $laporans->map(function ($laporan) {
            $fasilitas = $laporan->fasilitas;
            $kamar = $fasilitas?->kamar;
            $gedung = $kamar?->gedung ?? $fasilitas?->gedung;
            $penugasan = $laporan->penugasanPerbaikans->firstWhere('aktif', true);

            $statusMap = [
                'menunggu_distribusi' => ['label' => 'Menunggu Distribusi', 'color' => 'bg-error/10 text-error'],
                'diajukan' => ['label' => 'Menunggu Disposisi', 'color' => 'bg-error/10 text-error'],
                'ditugaskan' => ['label' => 'Ditugaskan ke Teknisi', 'color' => 'bg-secondary/10 text-secondary'],
                'dalam_pengerjaan' => ['label' => 'Dalam Perbaikan', 'color' => 'bg-[#C97D1A]/10 text-[#C97D1A]'],
                'tertunda' => ['label' => 'Tertunda', 'color' => 'bg-error/10 text-error'],
                'selesai' => ['label' => 'Selesai Diperbaiki', 'color' => 'bg-success/10 text-success'],
            ];

            $st = $statusMap[$laporan->status_perbaikan] ?? ['label' => ucfirst($laporan->status_perbaikan), 'color' => 'bg-surface-container text-on-surface'];
            $tahunTiket = $laporan->tanggal_lapor ? Carbon::parse($laporan->tanggal_lapor)->format('Y') : now()->format('Y');

            return [
                'id_laporan' => $laporan->id_laporan,
                'nomor_tiket' => 'TKT-'.$tahunTiket.'-'.str_pad($laporan->id_laporan, 4, '0', STR_PAD_LEFT),
                'fasilitas' => $fasilitas?->nama_fasilitas ?? 'Fasilitas Hunian',
                'kamar' => $kamar?->nomor_kamar ?? '-',
                'gedung' => $gedung?->nama_gedung ?? '-',
                'deskripsi' => $laporan->deskripsi,
                'foto' => $laporan->foto,
                'tanggal_lapor' => $laporan->tanggal_lapor ? Carbon::parse($laporan->tanggal_lapor)->format('d M Y') : '-',
                'teknisi' => $penugasan?->pengguna?->nama_lengkap ?? 'Menunggu Penugasan Teknisi',
                'status_label' => $st['label'],
                'status_color' => $st['color'],
                'stages' => app(RepairTimelineService::class)->steps($laporan),
            ];
        });

        return view('go.laporan-kerusakan', compact('stats', 'tikets', 'statusFilter'));
    }

    /**
     * Menyimpan laporan kerusakan baru dan memformat deskripsi standar.
     */
    public function store(SimpanLaporanKerusakanRequest $request)
    {
        return DB::transaction(function () use ($request) {
            $user = auth()->user();

            if ($request->filled('id_fasilitas')) {
                $fasilitas = Fasilitas::with('kamar.gedung', 'gedung')->where('aktif', true)->lockForUpdate()->findOrFail($request->id_fasilitas);
                if ($request->filled('id_kamar') && $fasilitas->id_kamar !== (int) $request->id_kamar) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['id_fasilitas' => 'Unit tidak sesuai kamar.']);
                }
                $buildingId = $fasilitas->id_gedung ?? $fasilitas->kamar?->id_gedung;
                if ($request->filled('id_gedung') && $buildingId !== (int) $request->id_gedung) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['id_fasilitas' => 'Unit tidak sesuai gedung.']);
                }
            } else {
                $namaKomponen = \Illuminate\Support\Str::squish($request->nama_komponen);
                $kamarId = $request->filled('id_kamar') ? (int) $request->id_kamar : null;
                $gedungId = (int) $request->id_gedung;
                $scope = $kamarId ? 'kamar' : 'gedung';
                if ($kamarId && ! Kamar::whereKey($kamarId)->where('id_gedung', $gedungId)->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['id_kamar' => 'Kamar tidak sesuai gedung.']);
                }
                $kind = \App\Models\JenisFasilitas::where('nama_fasilitas', $namaKomponen)->lockForUpdate()->first();
                if ($kind && (! $kind->aktif || ! in_array($kind->lingkup, [$scope, 'keduanya'], true))) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['nama_komponen' => 'Jenis tidak aktif atau lingkup tidak sesuai.']);
                }
                if (! $kind) $kind = \App\Models\JenisFasilitas::create(['nama_fasilitas' => $namaKomponen, 'lingkup' => $scope, 'aktif' => true]);
                $matches = Fasilitas::where('id_jenis_fasilitas', $kind->id_jenis_fasilitas)->where('aktif', true)
                    ->where('id_gedung', $kamarId ? null : $gedungId)->where('id_kamar', $kamarId)->lockForUpdate()->get();
                if ($matches->count() > 1) throw \Illuminate\Validation\ValidationException::withMessages(['id_fasilitas' => 'Terdapat beberapa unit sejenis. Pilih unit fasilitas secara spesifik.']);
                $fasilitas = $matches->first();
                if (! $fasilitas) {
                    $fasilitas = Fasilitas::create(['id_jenis_fasilitas' => $kind->id_jenis_fasilitas, 'id_gedung' => $kamarId ? null : $gedungId,
                        'id_kamar' => $kamarId, 'kondisi' => 'Rusak', 'aktif' => true]);
                } else {
                    $fasilitas->update(['kondisi' => 'Rusak']);
                }
                $fasilitas->load('kamar.gedung', 'gedung');
            }

            // Upload foto utama dan simpan foto tambahan bila ada
            $fotoPath = null;
            if ($request->hasFile('foto')) {
                $fotoPath = $request->file('foto')->store('kerusakan', 'public');
            } elseif ($request->hasFile('foto_jarak_dekat')) {
                $fotoPath = $request->file('foto_jarak_dekat')->store('kerusakan', 'public');
            } elseif ($request->hasFile('foto_sudut_ruang')) {
                $fotoPath = $request->file('foto_sudut_ruang')->store('kerusakan', 'public');
            } elseif ($request->hasFile('foto_ruang')) {
                $fotoPath = $request->file('foto_ruang')->store('kerusakan', 'public');
            } elseif ($request->hasFile('foto_tambahan')) {
                $fotoPath = $request->file('foto_tambahan')->store('kerusakan', 'public');
            }

            if ($fotoPath) {
                if ($request->hasFile('foto_ruang') && $request->hasFile('foto')) {
                    $request->file('foto_ruang')->store('kerusakan', 'public');
                }
                if ($request->hasFile('foto_tambahan') && ($request->hasFile('foto') || $request->hasFile('foto_ruang'))) {
                    $request->file('foto_tambahan')->store('kerusakan', 'public');
                }
            }

            // Standarisasi Format Deskripsi Kerusakan sesuai Catatan Teknis 2
            $sumberLabels = [
                'checkout' => 'Pengecekan Kamar',
                'routine' => 'Pemeriksaan Rutin GO',
                'resident' => 'Laporan Langsung Penghuni',
            ];
            $sumberText = $sumberLabels[$request->sumber_temuan ?? ($request->id_pengajuan ? 'checkout' : 'routine')] ?? 'Temuan GO';

            $auditRef = $request->id_pengajuan
                ? ('[Pengecekan Kamar #CHK-'.now()->format('Y').'-'.str_pad($request->id_pengajuan, 4, '0', STR_PAD_LEFT).']')
                : "[Laporan GO - {$sumberText}]";

            $sumber = $request->sumber_temuan ?? ($request->id_pengajuan ? 'checkout' : 'routine');
            $penghuniTag = ($sumber !== 'routine' && $request->filled('penghuni_terkait') && ! str_contains($request->penghuni_terkait, 'Belum ada penghuni aktif'))
                ? ' [Penghuni: '.trim($request->penghuni_terkait).']'
                : '';

            $namaFasilitas = $request->nama_komponen ? trim($request->nama_komponen) : $fasilitas->nama_fasilitas;
            $judul = $request->judul_kerusakan ? trim($request->judul_kerusakan).'. ' : '';
            $detail = trim($request->deskripsi);
            $kategori = $request->kategori_kerusakan ? ' [Kategori: '.strtoupper(trim($request->kategori_kerusakan)).']' : '';
            $aset = $request->kode_aset ? ' [Kode Aset: '.trim($request->kode_aset).']' : '';
            $urgensi = $request->tingkat_urgensi ? ' [Urgensi: '.strtoupper($request->tingkat_urgensi).']' : '';
            $dampak = $request->dampak_operasional === 'kritis' ? ' [Dampak: Kamar Butuh Relokasi]' : '';
            $teknisi = ''; // Penanggung jawab ditentukan oleh distribusi otomatis.
            $disposisi = $request->catatan_disposisi ? ' [Catatan Alat/Part: '.trim($request->catatan_disposisi).']' : '';

            $standardizedDeskripsi = sprintf(
                '%s Fasilitas %s rusak per temuan GO: %s%s%s%s%s%s%s%s%s',
                $auditRef,
                $namaFasilitas,
                $judul,
                $detail,
                $penghuniTag,
                $kategori,
                $aset,
                $urgensi,
                $dampak,
                $teknisi,
                $disposisi
            );

            // Simpan laporan kerusakan sesuai skema ERD
            $laporan = LaporanKerusakan::create([
                'id_pengguna' => $user->id_pengguna,
                'id_fasilitas' => $fasilitas->id_fasilitas,
                'deskripsi' => $standardizedDeskripsi,
                'foto' => $fotoPath,
                'tanggal_lapor' => now(),
                'status_perbaikan' => 'diajukan',
                'tanggal_selesai' => null,
            ]);

            app(RepairAssignmentService::class)->receive($laporan);

            // Jika fasilitas melekat pada kamar tertentu, perbarui status kamar menjadi dalam_perbaikan
            $kamarTarget = $fasilitas->kamar ?? ($request->filled('id_kamar') ? Kamar::find($request->id_kamar) : null);
            if ($kamarTarget) {
                $kamarTarget->update(['status_kamar' => 'dalam_perbaikan']);
            }

            $nomorTiket = 'TKT-'.now()->format('Y').'-'.str_pad($laporan->id_laporan, 4, '0', STR_PAD_LEFT);

            if ($request->wantsJson()) {
                return response()->json(['message' => 'Laporan '.$nomorTiket.' berhasil diajukan.', 'id_laporan' => $laporan->id_laporan], 201);
            }

            return redirect()->route('go.laporan-kerusakan.index')
                ->with('success', 'Tiket kerusakan #'.$nomorTiket.' berhasil diterbitkan dan diteruskan ke tim teknisi.');
        });
    }
}
