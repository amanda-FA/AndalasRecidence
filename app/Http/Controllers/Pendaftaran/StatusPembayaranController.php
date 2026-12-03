<?php

namespace App\Http\Controllers\Pendaftaran;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Pembayaran;
use App\Models\PendaftaranHunian;
use App\Services\MidtransSyncService;
use App\Services\PembayaranService;
use Illuminate\Http\Request;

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

        $pendaftaran = PendaftaranHunian::where(
            'id_client',
            $client->id_client
        )
            ->whereKey($bayar->id_pendaftaran)
            ->firstOrFail();

        abort_unless(
            $pendaftaran->status_pendaftaran === 'terverifikasi',
            403
        );

        try {

            $status = app(MidtransSyncService::class)
                ->sync($bayar);

            return response()->json([
                'midtrans_status' => $status,
            ])->header('Cache-Control', 'no-store');

        } catch (\Exception $e) {

            return response()->json([
                'message' =>
                    'Status Midtrans belum dapat disinkronkan. '
                    . 'Coba kembali.',
            ], 502)->header(
                'Cache-Control',
                'no-store'
            );
        }
    }
}
