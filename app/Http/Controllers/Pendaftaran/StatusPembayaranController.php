<?php

namespace App\Http\Controllers\Pendaftaran;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Pembayaran;
use App\Models\PendaftaranHunian;
use App\Services\MidtransSyncService;
use App\Services\PembayaranService;
use App\Services\PaymentClearanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class StatusPembayaranController extends Controller
{
    public function sync(
        Request $request,
        PembayaranService $service
    ) {
        abort_unless(
            app()->environment('local')
            && config('midtrans.is_production') === false,
            403
        );

        $data = $request->validate([
            'id_pembayaran' => 'required|integer',
        ]);

        $client = Client::with('jenisClient')
            ->where(
                'id_pengguna',
                $request->user()->getAuthIdentifier()
            )
            ->firstOrFail();

        abort_unless(
            $service->dapatMembayarMandiri(
                $service->getKategori($client)
            ),
            403
        );

        $bayar = Pembayaran::findOrFail(
            $data['id_pembayaran']
        );

        // Pastikan tagihan merupakan milik client.
        $pendaftaran = PendaftaranHunian::where(
            'id_client',
            $client->id_client
        )
            ->whereKey($bayar->id_pendaftaran)
            ->firstOrFail();

        $clearance = app(PaymentClearanceService::class);

        // Periksa apakah pembayaran sudah berhasil
        // diproses melalui webhook.
        if ($clearance->isPaid($bayar)) {
            return response()->json([
                'midtrans_status' => $bayar->midtrans_status,
                'is_paid' => true,
                'message' => 'Pembayaran berhasil.',
            ])->header('Cache-Control', 'no-store');
        }

        // Jangan melakukan sinkronisasi ulang
        // untuk transaksi yang sudah berakhir.
        if (in_array(
            $bayar->midtrans_status,
            ['expire', 'cancel', 'deny'],
            true
        )) {
            return response()->json([
                'midtrans_status' => $bayar->midtrans_status,
                'is_paid' => false,
            ])->header('Cache-Control', 'no-store');
        }

        // Pertahankan validasi logika bisnis.
        abort_unless(
            $service->canInitiate($pendaftaran),
            403
        );

        $isBsi = $bayar->bank === 'bsi'
            && $bayar->metode_bayar === 'snap';

        // BSI membutuhkan transaction ID dari Midtrans.
        // Menunggu webhook bukan merupakan kegagalan API.
        if (
            $isBsi
            && filled($bayar->midtrans_order_id)
            && blank($bayar->midtrans_transaction_id)
        ) {
            return response()->json([
                'midtrans_status' => 'pending',
                'is_paid' => false,
                'waiting_webhook' => true,
                'message' => 'Menunggu notifikasi pembayaran BSI.',
            ])->header('Cache-Control', 'no-store');
        }

        try {
            $status = app(MidtransSyncService::class)
                ->sync($bayar);

            $bayar->refresh();

            return response()->json([
                'midtrans_status' => $status,
                'is_paid' => $clearance->isPaid($bayar),
                'waiting_webhook' => false,
            ])->header('Cache-Control', 'no-store');

        } catch (\Exception $e) {
            Log::warning(
                'Pengecekan status pembayaran gagal.',
                [
                    'id_pembayaran' => $bayar->getKey(),
                    'exception' => get_class($e),
                ]
            );

            return response()->json([
                'message' => 'Status Midtrans belum dapat '
                    .'disinkronkan. Coba kembali.',
            ], 502)->header(
                'Cache-Control',
                'no-store'
            );
        }
    }
}
