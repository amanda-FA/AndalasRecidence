<?php

namespace App\Http\Controllers\VerifikasiCheckout;

use App\Http\Controllers\Controller;
use App\Models\PengajuanCheckout;
use App\Services\CheckoutLetterService;
use App\Services\CheckoutService;
use App\Services\PaymentClearanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class VerifikasiCheckoutController extends Controller
{
    public function index(Request $request)
    {
        $query = PengajuanCheckout::with([
            'penempatanKamar.pendaftaranHunian.client.pengguna',
            'penempatanKamar.kamar.gedung',
            'pengecekan.pengguna',
            'suratBebasAsrama',
        ]);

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

        $fotosPengecekan = Storage::disk('public')->files(
            "pengecekan/{$pengajuan->id_pengajuan}"
        );

        $paymentRegistration = $pengajuan->penempatanKamar->pendaftaranHunian;
        $clearance = app(PaymentClearanceService::class)->summary($paymentRegistration);
        $paymentLetter = app(PaymentClearanceService::class)->sync($paymentRegistration);

        $checkoutLetters = app(CheckoutLetterService::class)->issue($pengajuan);

        return view('verifikasi-checkout.show', compact(
            'checkoutLetters',
            'paymentRegistration', 'clearance', 'paymentLetter',
            'pengajuan',
            'fotosPengecekan'
        ));
    }

    public function setujui($id)
    {
        app(CheckoutService::class)->setujuiCheckout(PengajuanCheckout::findOrFail($id), Auth::id());

        return redirect()->route('fasilitator.verifikasi-checkout.show', $id)->with('success', 'Check-out disetujui dan dokumen diterbitkan sesuai kategori Client.');
    }

    public function tolak(Request $request, $id)
    {
        $data = $request->validate(['alasan_penolakan' => ['required', 'string', 'max:2000']]);
        app(CheckoutService::class)->tolakCheckout(PengajuanCheckout::findOrFail($id), $data['alasan_penolakan'], Auth::id());

        return redirect()->route('fasilitator.verifikasi-checkout.show', $id)->with('success', 'Pengajuan ditolak. Penempatan telah diselesaikan; surat ditunda hingga administrasi selesai.');
    }

    public function terbitkanSurat($id)
    {
        app(CheckoutService::class)->terbitkanSuratCheckout(PengajuanCheckout::findOrFail($id), Auth::id());

        return redirect()->back()->with('success', 'Surat check-out dan bebas asrama berhasil diterbitkan.');
    }
}
