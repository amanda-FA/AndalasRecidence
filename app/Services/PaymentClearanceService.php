<?php

namespace App\Services;

use App\Models\Pembayaran;
use App\Models\PendaftaranHunian;
use App\Models\PengajuanCheckout;
use App\Models\SuratPembayaran;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PaymentClearanceService
{
    public function reconcilePending(): void
    {
        PendaftaranHunian::whereIn('status_pendaftaran', ['menunggu_verifikasi', 'menunggu_pembayaran', 'menunggu', 'diajukan'])
            ->eachById(fn ($record) => $this->sync($record), 100, 'id_pendaftaran');
    }

    public function isPaid(Pembayaran $bill): bool
    {
        return $this->isOfficiallyPaid($bill) || $this->isSandboxPaid($bill);
    }

    public function isOfficiallyPaid(Pembayaran $bill): bool
    {
        return in_array($bill->status_pembayaran, ['lunas', 'terverifikasi'], true) && $bill->tanggal_bayar !== null;
    }

    private function isSandboxPaid(Pembayaran $bill): bool
    {
        return app()->environment('local') && config('midtrans.is_production') === false
            && $bill->midtrans_status === 'settlement' && $bill->paid_at && filled($bill->midtrans_order_id)
            && filled($bill->midtrans_transaction_id) && (filled($bill->va_number) || ($bill->bank === 'bsi' && $bill->metode_bayar === 'snap'));
    }

    public function summary(PendaftaranHunian $record): array
    {
        $bills = $record->pembayarans()->orderBy('id_pembayaran')->get();
        $total = (float) $bills->sum('jumlah');
        $paid = (float) $bills->filter(fn ($bill) => $this->isPaid($bill))->sum('jumlah');
        $settled = $bills->isNotEmpty() && $total > 0 && $bills->every(fn ($bill) => $this->isPaid($bill));
        $funded = in_array(app(PembayaranService::class)->getKategori($record->client), ['kipk', 'international_funded', 'summer_course'], true);
        $sandbox = $settled && $bills->contains(fn ($bill) => ! $this->isOfficiallyPaid($bill));
        $ready = $settled || ($funded && $total <= 0);

        return ['bills' => $bills, 'total' => $total, 'paid' => $paid, 'due' => max(0, $total - $paid),
            'settled' => $settled, 'ready' => $ready, 'funded' => $funded, 'sandbox' => $sandbox,
            'label' => $settled ? ($sandbox ? 'Lunas dalam pengujian Sandbox' : 'Seluruh Tagihan Lunas') : ($ready ? 'Pembiayaan KIP-K / Penanggung Biaya' : ($bills->isEmpty() ? 'Tagihan Belum Diterbitkan' : 'Belum Lunas'))];
    }

    public function sync(PendaftaranHunian $record): ?SuratPembayaran
    {
        return DB::transaction(function () use ($record) {
            $record = PendaftaranHunian::whereKey($record->id_pendaftaran)->lockForUpdate()->firstOrFail();
            $record->pembayarans()->orderBy('id_pembayaran')->lockForUpdate()->get();
            $summary = $this->summary($record);
            if (in_array($record->status_pendaftaran, ['menunggu_pembayaran', 'menunggu_verifikasi', 'menunggu', 'diajukan'], true)) {
                $record->update(['status_pendaftaran' => $summary['ready'] ? 'menunggu_verifikasi' : 'menunggu_pembayaran']);
            }
            if (! $summary['settled']) {
                return null;
            }
            $signature = $summary['bills']->map(fn ($bill) => [$bill->id_pembayaran, $bill->jumlah, $bill->tanggal_bayar?->toDateString(), $bill->paid_at?->toIso8601String(), $bill->status_pembayaran, $bill->midtrans_status])->all();
            $fingerprint = hash('sha256', json_encode([$record->id_pendaftaran, $summary['sandbox'], $signature]));
            $letter = SuratPembayaran::where('fingerprint', $fingerprint)->first();
            $record->loadMissing(['client.pengguna', 'client.jenisClient', 'gedung', 'tipeKamar', 'kamar.gedung', 'penempatanKamars.pengajuanCheckout']);
            $checkout = $record->penempatanKamars->pluck('pengajuanCheckout')->filter()->first(fn ($item) => $item->status_pengajuan === PengajuanCheckout::STATUS_DISETUJUI);
            if (! $letter) {
                $snapshot = [
                    'nama' => $record->client->pengguna->nama_lengkap, 'email' => $record->client->pengguna->email,
                    'nomor_identitas' => $record->client->nomor_identitas, 'fakultas' => null,
                    'kategori' => $record->client->jenisClient?->jenis, 'gedung' => $record->gedung?->nama_gedung ?? $record->kamar?->gedung?->nama_gedung,
                    'tipe' => $record->tipeKamar?->label, 'kamar' => $record->kamar?->nomor_kamar,
                    'total' => $summary['total'], 'tagihan' => $summary['bills']->pluck('id_pembayaran')->all(),
                    'tanggal_masuk' => $record->tanggal_masuk?->format('d/m/Y'), 'tanggal_keluar' => $record->rencana_keluar?->format('d/m/Y'),
                    'checkout_disetujui' => (bool) $checkout,
                ];
                $letter = SuratPembayaran::create(['id_pendaftaran' => $record->id_pendaftaran, 'fingerprint' => $fingerprint,
                    'nomor_surat' => 'SKM/AR/'.now()->year.'/'.$record->id_pendaftaran.'-'.strtoupper(substr($fingerprint, 0, 8)),
                    'sandbox' => $summary['sandbox'], 'snapshot' => $snapshot, 'tanggal_terbit' => now(),
                    'file_surat' => 'surat-pembayaran/'.$fingerprint.'.pdf']);
            }
            $updated = false;
            if ($checkout && ! $letter->snapshot['checkout_disetujui']) {
                $letter->update(['snapshot' => array_merge($letter->snapshot, ['checkout_disetujui' => true, 'kamar' => $record->kamar?->nomor_kamar])]);
                $updated = true;
            }
            if ($updated || ! Storage::disk('local')->exists($letter->file_surat)) {
                $pdf = Pdf::loadView('pembayaran.surat', ['letter' => $letter, 'data' => $letter->snapshot])->setPaper('a4')
                    ->setOptions(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'Times-Roman']);
                if (! Storage::disk('local')->put($letter->file_surat, $pdf->output())) {
                    throw new \RuntimeException('Surat pembayaran belum berhasil disimpan.');
                }
            }

            return $letter;
        }, 3);
    }
}
