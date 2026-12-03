<?php

namespace App\Http\Controllers\Pendaftaran;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Pembayaran;
use App\Models\PendaftaranHunian;
use App\Services\MidtransService;
use App\Services\PembayaranService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class StatusPembayaranController extends Controller
{
    public function sync(Request $request, PembayaranService $service)
    {
        abort_unless(app()->environment('local') && config('midtrans.is_production') === false, 403);

        $data = $request->validate(['id_pembayaran' => 'required|integer']);
        $client = Client::with('jenisClient')
            ->where('id_pengguna', $request->user()->getAuthIdentifier())->firstOrFail();
        abort_unless($service->dapatMembayarMandiri($service->getKategori($client)), 403);

        $bayar = Pembayaran::findOrFail($data['id_pembayaran']);
        $pendaftaran = PendaftaranHunian::where('id_client', $client->id_client)
            ->whereKey($bayar->id_pendaftaran)->firstOrFail();
        abort_unless($pendaftaran->status_pendaftaran === 'terverifikasi', 403);
        abort_unless($bayar->midtrans_order_id && $bayar->midtrans_transaction_id
            && $bayar->va_number && $bayar->bank === 'bni'
            && $bayar->metode_bayar === 'virtual_account'
            && $bayar->jumlah > 0 && $bayar->tanggal_bayar === null
            && in_array($bayar->status_pembayaran, ['menunggu', 'simulasi_gagal'], true), 409);

        try {
            $response = app(MidtransService::class)->getTransactionStatus($bayar->midtrans_order_id);
            $status = $response['transaction_status'] ?? null;
            if (($response['order_id'] ?? null) !== $bayar->midtrans_order_id
                || ($response['transaction_id'] ?? null) !== $bayar->midtrans_transaction_id
                || ($response['currency'] ?? null) !== 'IDR'
                || ($response['payment_type'] ?? null) !== 'bank_transfer'
                || ($response['va_numbers'][0]['bank'] ?? null) !== $bayar->bank
                || (string) ($response['va_numbers'][0]['va_number'] ?? '') !== (string) $bayar->va_number
                || !is_numeric($response['gross_amount'] ?? null)
                || (float) $response['gross_amount'] !== (float) $bayar->jumlah
                || !in_array($status, ['pending', 'settlement', 'expire', 'cancel', 'deny'], true)) {
                throw new \RuntimeException('Respons gateway tidak sesuai.');
            }
            $paidAt = null;
            if ($status === 'settlement') {
                if ((string) ($response['status_code'] ?? '') !== '200'
                    || (isset($response['fraud_status']) && $response['fraud_status'] !== 'accept')
                    || empty($response['settlement_time'])) {
                    throw new \RuntimeException('Settlement belum valid.');
                }
                $paidAt = Carbon::createFromFormat('Y-m-d H:i:s', $response['settlement_time'], 'Asia/Jakarta')
                    ->setTimezone(config('app.timezone', 'UTC'));
            }

            $result = DB::transaction(function () use ($bayar, $status, $paidAt) {
                $locked = Pembayaran::whereKey($bayar->getKey())->lockForUpdate()->firstOrFail();
                if ($locked->midtrans_order_id !== $bayar->midtrans_order_id
                    || $locked->midtrans_transaction_id !== $bayar->midtrans_transaction_id
                    || (float) $locked->jumlah !== (float) $bayar->jumlah
                    || $locked->tanggal_bayar !== null
                    || !in_array($locked->status_pembayaran, ['menunggu', 'simulasi_gagal'], true)) {
                    throw new \RuntimeException('Tagihan berubah saat sinkronisasi.');
                }
                // Jangan biarkan respons pending yang terlambat menimpa settlement.
                if (!in_array($locked->midtrans_status, ['settlement', 'expire', 'cancel', 'deny'], true)) {
                    $locked->midtrans_status = $status;
                    if ($status === 'settlement') $locked->paid_at = $paidAt;
                    $locked->save();
                }
                return $locked->midtrans_status;
            });

            return response()->json(['midtrans_status' => $result])->header('Cache-Control', 'no-store');
        } catch (\Exception $e) {
            return response()->json(['message' => 'Status Midtrans belum dapat disinkronkan. Coba kembali.'], 502)
                ->header('Cache-Control', 'no-store');
        }
    }
}
