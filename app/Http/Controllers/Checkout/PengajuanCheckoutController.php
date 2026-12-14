<?php

namespace App\Http\Controllers\Checkout;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Services\CheckoutLetterService;
use App\Services\CheckoutService;
use App\Services\PaymentClearanceService;
use Illuminate\Http\Request;

class PengajuanCheckoutController extends Controller
{
    private function client(Request $request): Client
    {
        abort_unless($request->user()->hasRole('Client'), 403);

        return Client::with(['pengguna', 'jenisClient'])->where('id_pengguna', $request->user()->id_pengguna)->firstOrFail();
    }

    public function index(Request $request, CheckoutService $service)
    {
        $client = $this->client($request);
        $kelayakan = $service->cekKelayakanCheckout($client);
        $penempatan = $kelayakan['penempatan'];
        $checkout = $kelayakan['checkout_aktif'];
        $paymentRegistration = $penempatan?->pendaftaranHunian;
        $clearance = $paymentRegistration ? app(PaymentClearanceService::class)->summary($paymentRegistration) : null;
        $paymentLetter = $paymentRegistration ? app(PaymentClearanceService::class)->sync($paymentRegistration) : null;
        $checkout?->loadMissing(['pengecekan.detailPengecekans.fasilitas', 'pengecekan.pengguna', 'fasilitator']);
        $checkoutLetters = $checkout ? app(CheckoutLetterService::class)->issue($checkout) : [];

        $minimumCheckoutDate = $service->minimumCheckoutDate($penempatan)->toDateString();
        return view('checkout.index', compact('minimumCheckoutDate', 'client', 'kelayakan', 'penempatan', 'checkout', 'paymentRegistration', 'clearance', 'paymentLetter', 'checkoutLetters'));
    }

    public function store(Request $request, CheckoutService $service)
    {
        $client = $this->client($request);
        $placement = $service->cekKelayakanCheckout($client)['penempatan'];
        $data = $request->validate(['tanggal_rencanaKeluar' => ['required', 'date', 'after_or_equal:'.$service->minimumCheckoutDate($placement)->toDateString()],
            'alasan' => ['required', 'string', 'max:1000'], 'catatan' => ['nullable', 'string', 'max:1000'], 'bukti_pembayaran' => ['prohibited']]);
        $service->ajukanCheckout($client, $data);

        return redirect()->route('checkout.index')->with('success', 'Pengajuan check-out dikirim ke antrean pemeriksaan GO.');
    }

    public function previewSurat(Request $request, CheckoutService $service)
    {
        $checkout = $service->cekKelayakanCheckout($this->client($request))['checkout_aktif'];
        abort_unless($checkout, 404);

        return app(CheckoutLetterController::class)->show($request, $checkout, 'bebas');
    }

    public function downloadSurat(Request $request, CheckoutService $service)
    {
        $request->query->set('download', 1);

        return $this->previewSurat($request, $service);
    }
}
