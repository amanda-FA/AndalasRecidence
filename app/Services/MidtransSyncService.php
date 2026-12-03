<?php

namespace App\Services;

use App\Models\Pembayaran;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MidtransSyncService
{
    public function __construct(
        private MidtransService $midtrans
    ) {}

    public function sync(Pembayaran $bayar): string
    {
        if (!app()->environment('local')
            || config('midtrans.is_production') !== false) {
            throw new RuntimeException(
                'Sinkronisasi hanya tersedia untuk Sandbox.'
            );
        }

        if (!$bayar->midtrans_order_id
            || !$bayar->midtrans_transaction_id
            || !$bayar->va_number
            || $bayar->bank !== 'bni'
            || $bayar->metode_bayar !== 'virtual_account'
            || $bayar->jumlah <= 0
            || $bayar->tanggal_bayar !== null
            || !in_array(
                $bayar->status_pembayaran,
                ['menunggu', 'simulasi_gagal'],
                true
            )) {
            throw new RuntimeException(
                'Tagihan tidak memenuhi syarat sinkronisasi.'
            );
        }

        $response = $this->midtrans->getTransactionStatus(
            $bayar->midtrans_order_id
        );

        $status = $response['transaction_status'] ?? null;

        if (
            ($response['order_id'] ?? null)
                !== $bayar->midtrans_order_id

            || ($response['transaction_id'] ?? null)
                !== $bayar->midtrans_transaction_id

            || ($response['currency'] ?? null) !== 'IDR'

            || ($response['payment_type'] ?? null)
                !== 'bank_transfer'

            || ($response['va_numbers'][0]['bank'] ?? null)
                !== $bayar->bank

            || (string) ($response['va_numbers'][0]['va_number'] ?? '')
                !== (string) $bayar->va_number

            || !is_numeric($response['gross_amount'] ?? null)

            || (float) $response['gross_amount']
                !== (float) $bayar->jumlah

            || !in_array(
                $status,
                ['pending', 'settlement', 'expire', 'cancel', 'deny'],
                true
            )
        ) {
            throw new RuntimeException(
                'Respons transaksi Midtrans tidak sesuai.'
            );
        }

        $paidAt = null;

        if ($status === 'settlement') {

            if (
                (string) ($response['status_code'] ?? '') !== '200'

                || (isset($response['fraud_status'])
                    && $response['fraud_status'] !== 'accept')

                || empty($response['settlement_time'])
            ) {
                throw new RuntimeException(
                    'Settlement Midtrans belum valid.'
                );
            }

            $paidAt = Carbon::createFromFormat(
                'Y-m-d H:i:s',
                $response['settlement_time'],
                'Asia/Jakarta'
            )->setTimezone(
                config('app.timezone', 'UTC')
            );
        }

        return DB::transaction(function () use (
            $bayar,
            $status,
            $paidAt
        ) {

            $locked = Pembayaran::whereKey($bayar->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $locked->midtrans_order_id
                    !== $bayar->midtrans_order_id

                || $locked->midtrans_transaction_id
                    !== $bayar->midtrans_transaction_id

                || (float) $locked->jumlah
                    !== (float) $bayar->jumlah

                || $locked->bank !== $bayar->bank

                || $locked->va_number !== $bayar->va_number

                || $locked->metode_bayar !== 'virtual_account'

                || $locked->tanggal_bayar !== null

                || !in_array(
                    $locked->status_pembayaran,
                    ['menunggu', 'simulasi_gagal'],
                    true
                )
            ) {
                throw new RuntimeException(
                    'Tagihan berubah saat sinkronisasi.'
                );
            }

            // Mencegah notifikasi berulang atau respons lama
            // menimpa status transaksi yang sudah selesai.

            if (in_array(
                $locked->midtrans_status,
                ['settlement', 'expire', 'cancel', 'deny'],
                true
            )) {
                return $locked->midtrans_status;
            }

            $locked->midtrans_status = $status;

            if ($status === 'settlement') {
                $locked->paid_at = $paidAt;
            }

            // Sandbox bukan pelunasan uang sungguhan.
            // status_pembayaran dan tanggal_bayar
            // tidak diubah menjadi pelunasan resmi.

            $locked->save();

            return $locked->midtrans_status;
        });
    }
}
