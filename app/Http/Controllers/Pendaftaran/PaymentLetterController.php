<?php

namespace App\Http\Controllers\Pendaftaran;

use App\Http\Controllers\Controller;
use App\Models\PendaftaranHunian;
use App\Services\PaymentClearanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PaymentLetterController extends Controller
{
    public function show(Request $request, PendaftaranHunian $pendaftaran, PaymentClearanceService $service)
    {
        $user = $request->user();
        abort_unless($user->hasRole(['Admin Layanan', 'Pimpinan'])
            || ($user->hasRole('Client') && $pendaftaran->client->id_pengguna === $user->id_pengguna)
            || ($user->hasRole(['Fasilitator', 'Pimpinan']) && $pendaftaran->penempatanKamars()->whereHas('pengajuanCheckout')->exists()), 404);
        $letter = $service->sync($pendaftaran);
        abort_unless($letter, 404, 'Surat tersedia setelah seluruh tagihan lunas.');
        $disk = Storage::disk('local');
        $name = ($letter->sandbox ? 'SIMULASI-' : '').'Surat-Telah-Membayar-'.$pendaftaran->id_pendaftaran.'.pdf';
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];

        if ($request->boolean('preview') && ! $request->boolean('download')) {
            return response()->view('pembayaran.surat', [
                'letter' => $letter, 'data' => $letter->snapshot, 'preview' => true,
                'documentTitle' => 'Surat Keterangan Telah Membayar',
                'downloadUrl' => route('payment-letter.show', [$pendaftaran, 'download' => 1]),
            ], 200, $headers);
        }

        return $request->boolean('download') ? $disk->download($letter->file_surat, $name, $headers) : $disk->response($letter->file_surat, $name, $headers);
    }
}
