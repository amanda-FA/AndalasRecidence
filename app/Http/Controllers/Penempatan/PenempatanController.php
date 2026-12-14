<?php

namespace App\Http\Controllers\Penempatan;

use App\Http\Controllers\Controller;
use App\Models\PendaftaranHunian;
use App\Models\PenempatanKamar;
use App\Services\CheckoutLetterService;
use App\Services\PaymentClearanceService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PenempatanController extends Controller
{
    public function show(Request $request, int $penempatan)
    {
        $placement = PenempatanKamar::forUser($request->user()->getAuthIdentifier())
            ->with(['kamar.gedung', 'kamar.tipeKamar', 'admin', 'pendaftaranHunian.client.pengguna',
                'pendaftaranHunian.client.jenisClient', 'pendaftaranHunian.periode', 'pengajuanCheckout.fasilitator'])
            ->where('status_penempatan', 'selesai')->whereNotNull('tanggal_keluar')->findOrFail($penempatan);
        $registration = $placement->pendaftaranHunian;
        $checkout = $placement->pengajuanCheckout;
        $paymentLetter = app(PaymentClearanceService::class)->sync($registration);
        $checkoutLetters = $checkout ? app(CheckoutLetterService::class)->issue($checkout) : [];
        $documents = [];
        if ($paymentLetter) {
            $documents[] = ['title' => 'Surat Keterangan Telah Membayar', 'letter' => $paymentLetter,
                'url' => route('payment-letter.show', $registration)];
        }
        foreach ($checkoutLetters as $type => $letter) {
            $documents[] = ['title' => $type === 'bebas' ? 'Surat Keterangan Bebas Asrama' : 'Surat Check-out',
                'letter' => $letter, 'url' => route('checkout.letter', [$checkout, $type])];
        }

        return response()->view('penempatan._detail', compact('placement', 'registration', 'checkout', 'documents'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request): View
    {
        $today = today('Asia/Jakarta')->toDateString();
        $placements = PenempatanKamar::forUser($request->user()->getAuthIdentifier())
            ->with(['kamar.gedung', 'kamar.tipeKamar', 'pendaftaranHunian.periode', 'admin', 'pengajuanCheckout'])
            ->orderByDesc('tanggal_masuk')->orderByDesc('id_penempatan')->get();
        $current = $placements->filter(fn ($placement) => $placement->status_penempatan === 'aktif'
            && $placement->tanggal_keluar === null && $placement->tanggal_masuk->toDateString() <= $today);
        $riwayat = $placements->map(function ($placement): array {
            $room = $placement->kamar;
            $building = $room?->gedung;
            // Kamar memiliki accessor tipeKamar untuk UI lama; ambil relasi yang sudah dimuat.
            $type = $room?->getRelation('tipeKamar');
            $period = $placement->pendaftaranHunian?->periode;

            return [
                'id_penempatan' => $placement->id_penempatan,
                'id_pendaftaran' => $placement->id_pendaftaran,
                'tanggal_daftar' => $placement->pendaftaranHunian?->tanggal_daftar?->toIso8601String(),
                'id_kamar' => $placement->id_kamar,
                'nomor_bed' => $placement->nomor_bed,
                'rencana_keluar' => $placement->batas_akhir_hunian?->format('d M Y'),
                'rencana_keluar_date' => $placement->batas_akhir_hunian?->toDateString(),
                'has_checkout' => $placement->pengajuanCheckout !== null,
                'has_pending_checkout' => $placement->pengajuanCheckout !== null && ! $placement->pengajuanCheckout->isRejected(),
                'jadwal_kunci' => $placement->jadwal_kunci_mulai?->format('d M Y H:i'),
                'lokasi_kunci' => $placement->lokasi_kunci,
                'penanggung_jawab' => $placement->penanggung_jawab,
                'kontak_penanggung_jawab' => $placement->kontak_penanggung_jawab,
                'id_admin' => $placement->id_admin,
                'nomor_kamar' => $room?->nomor_kamar ?? '—',
                'lantai' => $room?->lantai ?? '—',
                'nama_gedung' => $building?->nama_gedung ?? '—',
                'nama_singkat' => $building?->nama_gedung ?? '—',
                'jenis_penghuni' => $building?->jenis_penghuni ?? '—',
                'nama_tipe' => $type?->nama_tipe ?? '—',
                'kapasitas' => $type?->kapasitas ?? '—',
                'tahun_akademik' => $period?->tahun_akademik ?? '—',
                'nama_periode' => $period?->nama_periode ?? 'Tanpa periode',
                'tanggal_masuk' => $placement->tanggal_masuk?->toDateString(),
                'tanggal_keluar' => $placement->tanggal_keluar?->toDateString(),
                'status_penempatan' => $placement->status_penempatan,
                'admin' => $placement->admin?->nama_lengkap ?? 'Belum tercatat',
            ];
        });
        $currentId = $current->first()?->id_penempatan;
        $aktif = $riwayat->firstWhere('id_penempatan', $currentId);
        $sebelumnya = $aktif ? $riwayat->first(fn ($row) => $row['id_penempatan'] !== $currentId
            && $row['tanggal_keluar'] && $row['tanggal_keluar'] <= $aktif['tanggal_masuk']) : null;

        $registrations = PendaftaranHunian::whereHas('client', fn ($q) => $q->where('id_pengguna', $request->user()->getAuthIdentifier()))
            ->with(['periode', 'gedung', 'tipeKamar', 'admin'])->orderByDesc('id_pendaftaran')->get();
        $riwayatHunian = $riwayat->map(fn ($row) => $row + ['status' => $row['status_penempatan'], 'is_registration' => false]);
        foreach ($registrations as $registration) {
            // Pendaftaran yang telah ditempatkan diwakili oleh seluruh riwayat penempatannya.
            if ($placements->contains('id_pendaftaran', $registration->id_pendaftaran)) {
                continue;
            }
            $riwayatHunian->push([
                'id_pendaftaran' => $registration->id_pendaftaran, 'id_penempatan' => null,
                'tanggal_daftar' => $registration->tanggal_daftar?->toIso8601String(),
                'nama_gedung' => $registration->gedung?->nama_gedung ?? 'Ditempatkan Admin Layanan',
                'nama_tipe' => $registration->tipeKamar?->label, 'nomor_kamar' => null, 'lantai' => null,
                'tahun_akademik' => $registration->periode?->tahun_akademik ?? '—',
                'nama_periode' => $registration->periode?->nama_periode ?? 'Tanpa periode',
                'tanggal_masuk' => $registration->rencana_masuk?->toDateString(),
                'tanggal_keluar' => null, 'rencana_keluar' => $registration->rencana_keluar?->format('d M Y'),
                'rencana_keluar_date' => $registration->rencana_keluar?->toDateString(),
                'has_pending_checkout' => false,
                'status' => $registration->status_pendaftaran, 'is_registration' => true,
                'admin' => $registration->admin?->nama_lengkap ?? 'Belum ditetapkan',
            ]);
        }
        $riwayatHunian = $riwayatHunian->sortByDesc(fn ($row) => $row['tanggal_masuk'] ?? $row['tanggal_daftar'] ?? '')->values();

        $notices = $placements->filter(fn ($placement) => $placement->id_penempatan === $currentId || $placement->id_penempatan === $placements->first()?->id_penempatan)
            ->map(fn ($placement) => app(\App\Services\CheckoutService::class)->housingNotice($placement))->filter()->values();
        return view('penempatan.index', compact('notices', 'riwayat', 'aktif', 'sebelumnya', 'riwayatHunian', 'today') + ['jumlahAktif' => $current->count()]);
    }
}
