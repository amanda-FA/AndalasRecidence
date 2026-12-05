<?php

namespace App\Services;

use App\Models\Client;
use App\Models\PengajuanCheckout;
use App\Models\SuratBebasAsrama;
use App\Models\SuratCheckout;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CheckoutLetterService
{
    public function isKipk(Client $client): bool
    {
        return app(PembayaranService::class)->getKategori($client) === 'kipk';
    }

    public function issue(PengajuanCheckout $checkout): array
    {
        return DB::transaction(function () use ($checkout) {
            $checkout = PengajuanCheckout::with(['penempatanKamar.pendaftaranHunian.client.pengguna', 'penempatanKamar.kamar.gedung', 'fasilitator', 'pengecekan'])
                ->whereKey($checkout->id_pengajuan)->lockForUpdate()->firstOrFail();
            $placement = $checkout->penempatanKamar;
            $record = $placement->pendaftaranHunian;
            $payment = app(PaymentClearanceService::class)->summary($record);
            if (! $checkout->isApproved() || $placement->status_penempatan === 'aktif' || ! $placement->tanggal_keluar
                || $checkout->pengecekan?->status_verifikasi !== 'selesai' || ! $payment['ready']) {
                return [];
            }
            $client = $record->client;
            $snapshot = ['nama' => $client->pengguna->nama_lengkap, 'nomor_identitas' => $client->nomor_identitas,
                'kategori' => $client->jenisClient?->jenis, 'gedung' => $placement->kamar->gedung?->nama_gedung,
                'kamar' => $placement->kamar->nomor_kamar, 'bed' => $placement->nomor_bed,
                'tanggal_masuk' => $placement->tanggal_masuk?->format('d/m/Y'), 'tanggal_keluar' => $placement->tanggal_keluar->format('d/m/Y'),
                'petugas' => $checkout->fasilitator?->nama_lengkap, 'sandbox' => $payment['sandbox']];
            $letters = [];
            foreach (['checkout' => SuratCheckout::class, 'bebas' => SuratBebasAsrama::class] as $type => $model) {
                if ($type === 'bebas' && ! $this->isKipk($client)) {
                    continue;
                }
                $prefix = $type === 'bebas' ? 'SKBA' : 'SCO';
                $title = $type === 'bebas' ? 'Surat Keterangan Bebas Asrama' : 'Surat Keterangan Check-out';
                $letter = $model::firstOrCreate(['id_pengajuan' => $checkout->id_pengajuan], [
                    'jenis_surat' => $title, 'nomor_surat' => $prefix.'/AR/'.now('Asia/Jakarta')->year.'/'.str_pad($checkout->id_pengajuan, 6, '0', STR_PAD_LEFT),
                    'tanggal_terbit' => $checkout->tangal_verifikasi ?? today('Asia/Jakarta'), 'snapshot' => $snapshot,
                ]);
                if (! $letter->snapshot || ! $letter->file_surat || ! Storage::disk('local')->exists($letter->file_surat)) {
                    $path = 'surat-checkout/'.$type.'-'.$checkout->id_pengajuan.'.pdf';
                    $letter->snapshot ??= $snapshot;
                    $pdf = Pdf::loadView('checkout.surat', ['letter' => $letter, 'data' => $letter->snapshot, 'documentTitle' => $title, 'isBebas' => $type === 'bebas'])
                        ->setPaper('a4')->setOptions(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'Times-Roman']);
                    if (! Storage::disk('local')->put($path, $pdf->output())) {
                        throw new \RuntimeException('Surat check-out belum berhasil disimpan.');
                    }
                    $letter->file_surat = $path;
                    $letter->save();
                }
                $letters[$type] = $letter;
            }

            return $letters;
        }, 3);
    }
}
