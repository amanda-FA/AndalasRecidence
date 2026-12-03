<?php

namespace App\Http\Controllers\GO;

use App\Http\Controllers\Controller;
use App\Models\Pengecekan;
use App\Models\LaporanKerusakan;
use Illuminate\Support\Facades\Storage;

class RiwayatPengecekanController extends Controller
{
    /**
     * Menampilkan daftar riwayat pengecekan yang telah selesai.
     */
    public function index()
    {
        $pengecekans = Pengecekan::with([
            'pengajuanCheckout.penempatanKamar.kamar.gedung',
            'pengajuanCheckout.penempatanKamar.pendaftaranHunian.client.pengguna',
            'pengajuanCheckout.suratCheckout',
            'pengajuanCheckout.suratBebasAsrama',
            'pengguna',
        ])
            ->where('status_verifikasi', 'selesai')
            ->orderByDesc('tanggal_cek')
            ->orderByDesc('id_pengecekan')
            ->get();

        // Statistik riwayat pengecekan.
        $totalDiperiksa = $pengecekans->count();

        $layakHuni = $pengecekans
            ->where('kondisi_kamar', 'baik')
            ->count();

        $tingkatKelayakan = $totalDiperiksa > 0
            ? round(($layakHuni / $totalDiperiksa) * 100)
            : 0;

        $temuanKerusakan = LaporanKerusakan::count();

        $stats = [
            'total_diperiksa' => $totalDiperiksa,
            'tingkat_kelayakan' => $tingkatKelayakan,
            'temuan_kerusakan' => $temuanKerusakan,
            'rata_rata_audit' => 20,
        ];

        $metrics = $stats;

        // Mengolah data untuk halaman riwayat.
        $riwayat = $pengecekans->map(function ($cek) {

            $checkout = $cek->pengajuanCheckout;
            $penempatan = $checkout?->penempatanKamar;
            $kamar = $penempatan?->kamar;
            $gedung = $kamar?->gedung;

            $client = $penempatan?->pendaftaranHunian?->client;
            $pengguna = $client?->pengguna;

            $item = new \stdClass();

            $item->id = $cek->id_pengecekan;

            $item->pengguna = (object) [
                'nama_lengkap' => $pengguna?->nama_lengkap ?? 'N/A',
            ];

            $item->gedung = (object) [
                'nama_gedung' => $gedung?->nama_gedung ?? '-',
            ];

            $item->kamar = (object) [
                'nomor_kamar' => $kamar?->nomor_kamar ?? '-',
            ];

            $item->tanggal_audit = $cek->tanggal_cek ?? now();
            $item->kondisi = $cek->kondisi_kamar ?? 'baik';

            // Mengambil status langsung dari tabel pengecekan.
            $item->kunci_fisik = $cek->kunci_fisik;
            $item->rfid_valid = $cek->rfid_valid;

            // Status validasi akhir Fasilitator.
            $item->validasi = !empty($checkout?->suratBebasAsrama)
                || in_array(
                    $checkout?->status_pengajuan,
                    ['disetujui', 'selesai'],
                    true
                );

            $item->petugas = (object) [
                'nama_lengkap' => $cek->pengguna?->nama_lengkap ?? '-',
            ];

            return $item;
        });

        return view('go.riwayat-pengecekan', compact(
            'stats',
            'metrics',
            'riwayat'
        ));
    }

    /**
     * Menampilkan detail hasil pemeriksaan yang sudah selesai.
     */
    public function show($id)
    {
        $pengecekan = Pengecekan::with([
            'pengguna',
            'detailPengecekans.fasilitas',
            'pengajuanCheckout.penempatanKamar.kamar.gedung',
            'pengajuanCheckout.penempatanKamar.pendaftaranHunian.client.pengguna',
        ])
            ->where('status_verifikasi', 'selesai')
            ->findOrFail($id);

        $checkout = $pengecekan->pengajuanCheckout;
        $penempatan = $checkout?->penempatanKamar;
        $kamar = $penempatan?->kamar;
        $gedung = $kamar?->gedung;

        $client = $penempatan?->pendaftaranHunian?->client;
        $mahasiswa = $client?->pengguna;

        // Mengambil dokumentasi foto pemeriksaan.
        $fotoPengecekan = Storage::disk('public')->files(
            "pengecekan/{$pengecekan->id_pengajuan}"
        );

        return view('go.detail-riwayat-pengecekan', compact(
            'pengecekan',
            'checkout',
            'kamar',
            'gedung',
            'mahasiswa',
            'client',
            'fotoPengecekan'
        ));
    }
}
