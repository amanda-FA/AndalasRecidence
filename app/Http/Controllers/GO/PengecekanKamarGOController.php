<?php

namespace App\Http\Controllers\GO;

use App\Http\Controllers\Controller;
use App\Http\Requests\GO\SimpanPengecekanRequest;
use App\Models\DetailPengecekan;
use App\Models\Gedung;
use App\Models\PengajuanCheckout;
use App\Models\Pengecekan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PengecekanKamarGOController extends Controller
{
    /**
     * Menampilkan daftar antrean pengecekan kamar untuk GO.
     */
    public function index(Request $request)
    {
        $statusFilter = $request->query('status', '');
        $gedungFilter = $request->query('gedung', 'all');
        $sort = $request->query('sort', 'terbaru');
        $search = $request->query('search');

        $gedungList = Gedung::orderBy('nama_gedung')
            ->pluck('nama_gedung', 'id_gedung');

        $query = PengajuanCheckout::with([
            'penempatanKamar.kamar.gedung',
            'penempatanKamar.pendaftaranHunian.client.pengguna',
            'pengecekan.pengguna',
        ])
            ->whereIn('status_pengajuan', [
                PengajuanCheckout::STATUS_DIAJUKAN,
                PengajuanCheckout::STATUS_AUDIT_GO,
                'dalam_pengecekan',
            ])
            ->whereDoesntHave('pengecekan', function ($q) {
                $q->where('status_verifikasi', 'selesai');
            });

        if ($search) {
            $query->where(function ($outer) use ($search) {
                $outer->whereHas(
                    'penempatanKamar.pendaftaranHunian.client.pengguna',
                    function ($q) use ($search) {
                        $q->where('nama_lengkap', 'like', "%{$search}%")
                            ->orWhere('username', 'like', "%{$search}%");
                    }
                )->orWhereHas('penempatanKamar.kamar', function ($q) use ($search) {
                    $q->where('nomor_kamar', 'like', "%{$search}%");
                });
            });
        }

        if ($gedungFilter && $gedungFilter !== 'all') {
            $query->whereHas('penempatanKamar.kamar', function ($q) use ($gedungFilter) {
                $q->where('id_gedung', $gedungFilter);
            });
        }

        if ($statusFilter === 'menunggu') {
            $query->where(
                'status_pengajuan',
                PengajuanCheckout::STATUS_DIAJUKAN
            );
        } elseif ($statusFilter === 'sedang_diperiksa') {
            $query->whereIn('status_pengajuan', [
                PengajuanCheckout::STATUS_AUDIT_GO,
                'dalam_pengecekan',
            ]);
        }

        $query->orderBy(
            'tanggal_pengajuan',
            $sort === 'terlama' ? 'asc' : 'desc'
        )->orderBy(
            'id_pengajuan',
            $sort === 'terlama' ? 'asc' : 'desc'
        );

        $allCheckouts = $query->get();

        $stats = [
            'total' => PengajuanCheckout::whereIn('status_pengajuan', [
                PengajuanCheckout::STATUS_DIAJUKAN,
                PengajuanCheckout::STATUS_AUDIT_GO,
                'dalam_pengecekan',
            ])->whereDoesntHave('pengecekan', function ($q) {
                $q->where('status_verifikasi', 'selesai');
            })->count(),

            'menunggu' => PengajuanCheckout::where(
                'status_pengajuan',
                PengajuanCheckout::STATUS_DIAJUKAN
            )->whereDoesntHave('pengecekan', function ($q) {
                $q->where('status_verifikasi', 'selesai');
            })->count(),

            'sedang_diperiksa' => PengajuanCheckout::whereIn('status_pengajuan', [
                PengajuanCheckout::STATUS_AUDIT_GO,
                'dalam_pengecekan',
            ])->whereDoesntHave('pengecekan', function ($q) {
                $q->where('status_verifikasi', 'selesai');
            })->count(),

            'selesai' => Pengecekan::where('status_verifikasi', 'selesai')->count(),
        ];

        $antrean = $allCheckouts->map(function ($checkout) {
            $penempatan = $checkout->penempatanKamar;
            $kamar = $penempatan?->kamar;
            $gedung = $kamar?->gedung;
            $client = $penempatan?->pendaftaranHunian?->client;
            $pengguna = $client?->pengguna;
            $pengecekan = $checkout->pengecekan;

            $statusPengajuan = $checkout->status_pengajuan;
            $statusSlug = 'menunggu';
            $statusLabel = 'Menunggu Pengecekan';
            $statusBadge = 'bg-[#C97D1A]/10 text-[#C97D1A] border-[#C97D1A]/20';

            if (in_array($statusPengajuan, [
                PengajuanCheckout::STATUS_AUDIT_GO,
                'dalam_pengecekan',
            ], true)) {
                $statusSlug = 'sedang_diperiksa';
                $statusLabel = 'Sedang Diperiksa';
                $statusBadge = 'bg-secondary/10 text-secondary border-secondary/20';
            } elseif (in_array($statusPengajuan, [
                PengajuanCheckout::STATUS_MENUNGGU_PERSETUJUAN,
                PengajuanCheckout::STATUS_DISETUJUI,
                'selesai',
            ], true)) {
                $statusSlug = 'selesai';
                $statusLabel = 'Pemeriksaan Selesai';
                $statusBadge = 'bg-success/10 text-success border-success/20';
            }

            $tglFormat = $checkout->tanggal_rencanaKeluar
                ? Carbon::parse($checkout->tanggal_rencanaKeluar)->translatedFormat('d M Y')
                : '-';

            return [
                'id_pengajuan' => $checkout->id_pengajuan,
                'no_audit' => '#CHK-'.now()->format('Y').'-'.str_pad(
                    $checkout->id_pengajuan,
                    4,
                    '0',
                    STR_PAD_LEFT
                ),
                'nama' => $pengguna?->nama_lengkap ?? 'Mahasiswa',
                'nama_mahasiswa' => $pengguna?->nama_lengkap ?? 'Mahasiswa',
                'nim' => $client?->nomor_identitas ?? '-',
                'gedung' => $gedung?->nama_gedung ?? 'Gedung Asrama',
                'kamar' => $kamar?->nomor_kamar ?? '-',
                'bed' => $penempatan?->nomor_bed
                    ? 'Bed '.chr(64 + $penempatan->nomor_bed)
                    : 'Bed A',
                'tanggal_checkout_formatted' => $tglFormat,
                'tanggal_rencanaKeluar' => $tglFormat,
                'status' => $statusSlug,
                'status_pengajuan' => $statusPengajuan,
                'status_label' => $statusLabel,
                'status_badge' => $statusBadge,
                'petugas' => $pengecekan?->pengguna?->nama_lengkap ?? '-',
                'kondisi_kamar' => $pengecekan?->kondisi_kamar ?? 'Belum Diperiksa',
                'status_verifikasi' => $pengecekan?->status_verifikasi ?? 'draft',
            ];
        });

        return view('go.pengecekan-kamar', compact(
            'antrean',
            'stats',
            'statusFilter',
            'gedungList',
            'gedungFilter',
            'sort'
        ));
    }

    /**
     * Memulai proses audit fisik kamar oleh GO.
     */
    private function checkoutForInspection($id): PengajuanCheckout
    {
        $checkout = PengajuanCheckout::with(['penempatanKamar.kamar.gedung', 'penempatanKamar.kamar.fasilitas',
            'penempatanKamar.pendaftaranHunian.client.pengguna', 'pengecekan.detailPengecekans.fasilitas'])->findOrFail($id);
        abort_unless(in_array($checkout->status_pengajuan, [PengajuanCheckout::STATUS_DIAJUKAN, PengajuanCheckout::STATUS_AUDIT_GO, 'dalam_pengecekan'], true), 422, 'Pengajuan ini tidak lagi berada pada tahap pemeriksaan GO.');

        return $checkout;
    }

    public function mulai($id)
    {
        DB::transaction(function () use ($id) {
            PengajuanCheckout::whereKey($id)->lockForUpdate()->firstOrFail();
            $checkout = $this->checkoutForInspection($id);
            $this->inspection($checkout);
            $checkout->update(['status_pengajuan' => PengajuanCheckout::STATUS_AUDIT_GO]);
        }, 3);

        return redirect()->route('go.pengecekan-kamar.show', $id);
    }

    private function inspection(PengajuanCheckout $checkout): Pengecekan
    {
        $inspection = Pengecekan::firstOrCreate(['id_pengajuan' => $checkout->id_pengajuan], ['id_pengguna' => auth()->id(),
            'tanggal_cek' => today('Asia/Jakarta'), 'kondisi_kamar' => 'dalam_pengecekan', 'status_verifikasi' => 'draft']);
        abort_if($inspection->status_verifikasi === 'selesai', 422, 'Pemeriksaan ini sudah selesai.');

        return $inspection;
    }

    public function show($id)
    {
        $checkout = $this->checkoutForInspection($id);
        $penempatan = $checkout->penempatanKamar;
        $kamar = $penempatan->kamar;
        $gedung = $kamar->gedung;
        $client = $penempatan->pendaftaranHunian->client;
        $pengguna = $client->pengguna;
        $pengecekan = $checkout->pengecekan;
        $fasilitasKamar = $kamar->fasilitas;
        $savedChecklist = $pengecekan?->detailPengecekans->keyBy('id_fasilitas') ?? collect();

        return view('go.form-pengecekan', compact('checkout', 'penempatan', 'kamar', 'gedung', 'client', 'pengguna', 'pengecekan', 'fasilitasKamar', 'savedChecklist'));
    }

    public function draft(SimpanPengecekanRequest $request, $id)
    {
        return $this->saveInspection($request, $id, false);
    }

    public function selesai(SimpanPengecekanRequest $request, $id)
    {
        return $this->saveInspection($request, $id, true);
    }

    private function saveInspection(SimpanPengecekanRequest $request, $id, bool $complete)
    {
        $newFiles = [];
        try {
            DB::transaction(function () use ($request, $id, $complete, &$newFiles) {
                $reference = PengajuanCheckout::with('penempatanKamar')->findOrFail($id)->penempatanKamar;
                \App\Models\PendaftaranHunian::whereKey($reference->id_pendaftaran)->lockForUpdate()->firstOrFail();
                \App\Models\Kamar::whereKey($reference->id_kamar)->lockForUpdate()->firstOrFail();
                \App\Models\PenempatanKamar::whereKey($reference->id_penempatan)->lockForUpdate()->firstOrFail();
                PengajuanCheckout::whereKey($id)->lockForUpdate()->firstOrFail();
                $checkout = $this->checkoutForInspection($id);
                $inspection = $this->inspection($checkout);
                $allowed = $checkout->penempatanKamar->kamar->fasilitas->keyBy('id_fasilitas');
                foreach ($request->validated('fasilitas', []) as $facilityId => $data) {
                    if (empty($data['kondisi'])) {
                        continue;
                    }
                    abort_unless($allowed->has($facilityId), 422, 'Fasilitas tidak sesuai kamar penghuni.');
                    $detail = DetailPengecekan::firstOrNew(['id_pengecekan' => $inspection->id_pengecekan, 'id_fasilitas' => $facilityId]);
                    $detail->kondisi = $data['kondisi'];
                    $detail->keterangan = $data['catatan'] ?? null;
                    if ($request->hasFile("fasilitas.$facilityId.foto")) {
                        $path = $request->file("fasilitas.$facilityId.foto")->store('pemeriksaan/'.$inspection->id_pengecekan.'/'.$facilityId, 'local');
                        if (! $path) {
                            throw new \RuntimeException('Foto pemeriksaan belum berhasil disimpan.');
                        }
                        $newFiles[] = $path;
                        $detail->file_foto = $path;
                    }
                    $detail->save();
                }
                $damaged = $inspection->detailPengecekans()->where('kondisi', 'rusak')->exists();
                $inspection->update(['id_pengguna' => auth()->id(), 'tanggal_cek' => today('Asia/Jakarta'), 'catatan' => $request->validated('catatan'),
                    'kondisi_kamar' => $damaged ? 'rusak' : ($complete ? 'baik' : 'dalam_pengecekan'), 'status_verifikasi' => $complete ? 'selesai' : 'draft']);
                if ($complete) {
                    app(\App\Services\CheckoutService::class)->completeInspection($checkout);
                } else {
                    $checkout->update(['status_pengajuan' => PengajuanCheckout::STATUS_AUDIT_GO]);
                }
            }, 3);
        } catch (\Throwable $error) {
            foreach ($newFiles as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }

        return redirect()->route('go.pengecekan-kamar.index')->with('success', $complete ? 'Pemeriksaan selesai dan diteruskan ke Fasilitator.' : 'Draf pemeriksaan berhasil disimpan.');
    }
}
