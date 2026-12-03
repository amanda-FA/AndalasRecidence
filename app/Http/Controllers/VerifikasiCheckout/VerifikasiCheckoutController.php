<?php

namespace App\Http\Controllers\VerifikasiCheckout;

use App\Http\Controllers\Controller;
use App\Models\PengajuanCheckout;
use App\Models\SuratBebasAsrama;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class VerifikasiCheckoutController extends Controller
{
    /**
     * Menampilkan daftar pengajuan check-out
     * dan bebas asrama untuk Fasilitator.
     */
    public function index(Request $request)
    {
        $query = PengajuanCheckout::with([
            'penempatanKamar.pendaftaranHunian.client.pengguna',
            'penempatanKamar.kamar.gedung',
            'pengecekan.pengguna',
            'suratBebasAsrama',
        ]);

        // Pencarian nama penghuni atau NIM
        if ($request->filled('search')) {
            $search = $request->search;

            $query->whereHas(
                'penempatanKamar.pendaftaranHunian.client',
                function ($client) use ($search) {
                    $client->where(
                        'nomor_identitas',
                        'like',
                        "%{$search}%"
                    )->orWhereHas(
                        'pengguna',
                        function ($pengguna) use ($search) {
                            $pengguna->where(
                                'nama_lengkap',
                                'like',
                                "%{$search}%"
                            );
                        }
                    );
                }
            );
        }

        // Filter status pengajuan
        if ($request->filled('status')) {
            $query->where(
                'status_pengajuan',
                $request->status
            );
        }

        $pengajuan = $query
            ->latest('id_pengajuan')
            ->paginate(10)
            ->withQueryString();

        // Statistik pengajuan
        $stats = [
            'total' => PengajuanCheckout::count(),

            'menunggu' => PengajuanCheckout::where(
                'status_pengajuan',
                PengajuanCheckout::STATUS_MENUNGGU_PERSETUJUAN
            )->count(),

            'disetujui' => PengajuanCheckout::where(
                'status_pengajuan',
                PengajuanCheckout::STATUS_DISETUJUI
            )->count(),

            'ditolak' => PengajuanCheckout::where(
                'status_pengajuan',
                PengajuanCheckout::STATUS_DITOLAK
            )->count(),
        ];

        return view('verifikasi-checkout.index', compact(
            'pengajuan',
            'stats'
        ));
    }

    /**
     * Menampilkan detail pengajuan check-out.
     */
    public function show($id)
    {
        $pengajuan = PengajuanCheckout::with([
            'penempatanKamar.pendaftaranHunian.client.pengguna',
            'penempatanKamar.kamar.gedung',
            'pengecekan.pengguna',
            'pengecekan.detailPengecekans.fasilitas',
            'suratBebasAsrama',
            'fasilitator',
        ])->findOrFail($id);

        // Mengambil dokumentasi foto pemeriksaan GO
        $fotosPengecekan = Storage::disk('public')->files(
            "pengecekan/{$pengajuan->id_pengajuan}"
        );

        return view('verifikasi-checkout.show', compact(
            'pengajuan',
            'fotosPengecekan'
        ));
    }

    /**
     * Menyetujui pengajuan check-out dan menerbitkan SKBA.
     */
    public function setujui($id)
    {
        DB::transaction(function () use ($id) {
            $pengajuan = PengajuanCheckout::where(
                'id_pengajuan',
                $id
            )->lockForUpdate()->firstOrFail();

            // Pastikan pengajuan masih menunggu persetujuan
            if (
                $pengajuan->status_pengajuan !==
                PengajuanCheckout::STATUS_MENUNGGU_PERSETUJUAN
            ) {
                abort(422, 'Pengajuan ini sudah diproses atau belum siap diverifikasi.');
            }

            // Pastikan pemeriksaan GO sudah selesai
            $pengecekan = $pengajuan->pengecekan;

            if (
                !$pengecekan ||
                $pengecekan->status_verifikasi !== 'selesai'
            ) {
                abort(422, 'Pemeriksaan General Office belum selesai.');
            }

            // Pastikan SKBA belum pernah diterbitkan
            if ($pengajuan->suratBebasAsrama()->exists()) {
                abort(422, 'SKBA untuk pengajuan ini sudah diterbitkan.');
            }

            $tahun = now()->format('Y');

            // Nomor surat sementara berdasarkan ID pengajuan
            $nomorSurat = 'SKBA/AR/' . $tahun . '/' .
                str_pad($pengajuan->id_pengajuan, 4, '0', STR_PAD_LEFT);

            // Simpan keputusan Fasilitator
            $pengajuan->update([
                'status_pengajuan' => PengajuanCheckout::STATUS_DISETUJUI,
                'id_fasilitator' => Auth::id(),
                'tangal_verifikasi' => now()->toDateString(),
                'alasan_penolakan' => null,
            ]);

            // Terbitkan SKBA otomatis
            $pengajuan->suratBebasAsrama()->create([
                'jenis_surat' => 'SKBA',
                'nomor_surat' => $nomorSurat,
                'tanggal_terbit' => now()->toDateString(),
                'file_surat' => null,
            ]);
        });

        return redirect()
            ->route('fasilitator.verifikasi-checkout.show', $id)
            ->with('success', 'Pengajuan berhasil disetujui dan SKBA berhasil diterbitkan.');
    }

    /**
     * Menolak pengajuan check-out.
     */
    public function tolak(Request $request, $id)
    {
        $validated = $request->validate([
            'alasan_penolakan' => [
                'required',
                'string',
            ],
        ], [
            'alasan_penolakan.required' => 'Alasan penolakan wajib diisi.',
            'alasan_penolakan.string' => 'Alasan penolakan harus berupa teks.',
        ]);

        DB::transaction(function () use ($id, $validated) {
            $pengajuan = PengajuanCheckout::where(
                'id_pengajuan',
                $id
            )->lockForUpdate()->firstOrFail();

            // Pastikan pengajuan masih menunggu persetujuan
            if (
                $pengajuan->status_pengajuan !==
                PengajuanCheckout::STATUS_MENUNGGU_PERSETUJUAN
            ) {
                abort(422, 'Pengajuan ini sudah diproses atau belum siap diverifikasi.');
            }

            // Pastikan pemeriksaan GO sudah selesai
            $pengecekan = $pengajuan->pengecekan;

            if (
                !$pengecekan ||
                $pengecekan->status_verifikasi !== 'selesai'
            ) {
                abort(422, 'Pemeriksaan General Office belum selesai.');
            }

            // Simpan keputusan penolakan
            $pengajuan->update([
                'status_pengajuan' => PengajuanCheckout::STATUS_DITOLAK,
                'id_fasilitator' => Auth::id(),
                'tangal_verifikasi' => now()->toDateString(),
                'alasan_penolakan' => $validated['alasan_penolakan'],
            ]);
        });

        return redirect()
            ->route('fasilitator.verifikasi-checkout.show', $id)
            ->with('success', 'Pengajuan check-out berhasil ditolak.');
    }
}
