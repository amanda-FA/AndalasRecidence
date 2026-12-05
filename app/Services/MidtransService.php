<?php

namespace App\Services;

use App\Models\Pembayaran;
use Midtrans\Config;
use Midtrans\CoreApi;
use Midtrans\Snap;
use Midtrans\Transaction;
use RuntimeException;

class MidtransService
{
    public function __construct()
    {
        if (blank(config('midtrans.server_key'))) {
            throw new RuntimeException(
                'Server Key Midtrans belum dikonfigurasi.'
            );
        }

        Config::$serverKey = config('midtrans.server_key');

        // Khusus pengujian capstone project.
        Config::$isProduction = false;

        Config::$isSanitized = true;
        Config::$is3ds = true;
    }

    /**
     * Membuat transaksi Virtual Account melalui Midtrans.
     */
    public function createVirtualAccount(
        Pembayaran $pembayaran,
        string $orderId,
        string $bank = 'bni'
    ): array {
        $bank = strtolower($bank);

        $allowedBanks = [
            'bni',
            'bri',
            'bca',
            'cimb',
        ];

        if (! in_array($bank, $allowedBanks, true)) {
            throw new RuntimeException(
                'Bank yang dipilih tidak didukung.'
            );
        }

        // Nominal wajib berasal dari database.
        $jumlah = (float) $pembayaran->jumlah;

        if ($jumlah <= 0 || floor($jumlah) !== $jumlah) {
            throw new RuntimeException(
                'Nominal pembayaran tidak valid.'
            );
        }

        if (in_array(
            $pembayaran->status_pembayaran,
            ['lunas', 'terverifikasi', 'simulasi_lunas'],
            true
        )) {
            throw new RuntimeException(
                'Tagihan sudah diselesaikan.'
            );
        }

        if ($pembayaran->status_pembayaran === 'menunggu_kipk') {
            throw new RuntimeException(
                'Tagihan KIP-K tidak menggunakan pembayaran mandiri.'
            );
        }

        // Data request Core API.
        $params = [
            'payment_type' => 'bank_transfer',

            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => (int) $jumlah,
            ],

            'bank_transfer' => [
                'bank' => $bank,
            ],
        ];

        $response = CoreApi::charge($params);

        return json_decode(
            json_encode($response, JSON_THROW_ON_ERROR),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    /**
     * Mengambil status transaksi langsung dari Midtrans.
     */
    public function getTransactionStatus(string $orderId): array
    {
        $response = Transaction::status($orderId);

        return json_decode(
            json_encode($response, JSON_THROW_ON_ERROR),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    public function createBsiCheckout(Pembayaran $payment): array
    {
        $amount = (float) $payment->jumlah;
        if ($amount <= 0 || floor($amount) !== $amount) {
            throw new RuntimeException('Nominal pembayaran tidak valid.');
        }
        $previousKey = Config::$paymentIdempotencyKey;
        $previousOptions = Config::$curlOptions;
        Config::$paymentIdempotencyKey = hash('sha256', 'bsi:'.$payment->midtrans_order_id);
        try {
            $response = Snap::createTransaction([
                'transaction_details' => ['order_id' => $payment->midtrans_order_id, 'gross_amount' => (int) $payment->jumlah],
                'enabled_payments' => ['bsi_va'],
                'callbacks' => ['finish' => route('pembayaran.index')],
            ]);
        } finally {
            Config::$paymentIdempotencyKey = $previousKey;
            Config::$curlOptions = $previousOptions;
        }

        return json_decode(json_encode($response, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    }

    public function getBsiTransactionStatus(string $transactionId): array
    {
        $previous = Config::$curlOptions;
        Config::$curlOptions[CURLOPT_HTTPHEADER] = array_merge(Config::$curlOptions[CURLOPT_HTTPHEADER] ?? [], ['transaction-source: SNAP_API']);
        try {
            return $this->getTransactionStatus($transactionId);
        } finally {
            Config::$curlOptions = $previous;
        }
    }
}
