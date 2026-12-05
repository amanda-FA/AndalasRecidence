<?php

namespace App\Http\Controllers\Pendaftaran;

use App\Http\Controllers\Controller;
use App\Models\Pembayaran;
use App\Services\MidtransSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MidtransWebhookController extends Controller
{
    public function handle(Request $request)
    {
        /*
        |--------------------------------------------------------------------------
        | Batasi penggunaan pada Sandbox
        |--------------------------------------------------------------------------
        */

        abort_unless(
            app()->environment('local')
            && config('midtrans.is_production') === false,
            403
        );

        /*
        |--------------------------------------------------------------------------
        | Validasi konfigurasi Signature Secret Key
        |--------------------------------------------------------------------------
        */

        $secretKey = config('midtrans.signature_secret_key');

        if (blank($secretKey)) {

            return response()->json([
                'message' => 'Webhook configuration unavailable.',
            ], 503);
        }

        /*
        |--------------------------------------------------------------------------
        | Validasi payload notifikasi
        |--------------------------------------------------------------------------
        */

        $data = $request->validate([
            'order_id' => [
                'required',
                'string',
                'max:100',
            ],

            'status_code' => [
                'required',
                'string',
                'regex:/^\d{3}$/',
            ],

            'gross_amount' => [
                'required',
                'string',
                'max:30',
                'regex:/^\d+(\.\d{1,2})?$/',
            ],

            'signature_key' => [
                'required',
                'string',
                'regex:/^[a-fA-F0-9]{128}$/',
            ],
        ]);

        /*
        |--------------------------------------------------------------------------
        | Verifikasi signature Midtrans
        |--------------------------------------------------------------------------
        */

        $expectedSignature = hash(
            'sha512',
            $data['order_id']
            .$data['status_code']
            .$data['gross_amount']
            .$secretKey
        );

        if (! hash_equals(
            $expectedSignature,
            strtolower($data['signature_key'])
        )) {

            Log::warning(
                'Webhook Midtrans ditolak: signature tidak valid.'
            );

            return response()->json([
                'message' => 'Invalid signature.',
            ], 403);
        }

        /*
        |--------------------------------------------------------------------------
        | Cari transaksi pembayaran
        |--------------------------------------------------------------------------
        */

        $bayar = Pembayaran::where(
            'midtrans_order_id',
            $data['order_id']
        )->first();

        if (! $bayar) {

            return response()->json([
                'message' => 'Transaction not found.',
            ], 404);
        }

        /*
        |--------------------------------------------------------------------------
        | Verifikasi status langsung melalui Midtrans API
        |--------------------------------------------------------------------------
        */

        try {

            $status = app(MidtransSyncService::class)
                ->sync($bayar, $request->validate(['transaction_id' => ['nullable', 'string', 'max:100']])['transaction_id'] ?? null);

            Log::info(
                'Midtrans Sandbox webhook berhasil diproses.',
                [
                    'id_pembayaran' => $bayar->getKey(),
                    'midtrans_status' => $status,
                ]
            );

            return response()->json([
                'message' => 'Notification processed.',
            ], 200);

        } catch (\Exception $e) {

            Log::warning(
                'Sinkronisasi webhook Midtrans gagal.',
                [
                    'id_pembayaran' => $bayar->getKey(),
                    'exception' => get_class($e),
                ]
            );

            return response()->json([
                'message' => 'Notification processing failed.',
            ], 503);
        }
    }
}
