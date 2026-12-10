<?php

namespace App\Http\Controllers\Checkout;

use App\Http\Controllers\Controller;
use App\Models\PengajuanCheckout;
use App\Services\CheckoutLetterService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CheckoutLetterController extends Controller
{
    public function show(Request $request, PengajuanCheckout $pengajuan, string $type)
    {
        abort_unless(in_array($type, ['checkout', 'bebas'], true), 404);
        $user = $request->user();
        $owner = $pengajuan->penempatanKamar->pendaftaranHunian->client->id_pengguna;
        abort_unless($user->hasRole(['Fasilitator', 'Pimpinan']) || ($user->hasRole('Client') && $owner === $user->id_pengguna), 404);
        $letter = app(CheckoutLetterService::class)->issue($pengajuan)[$type] ?? null;
        abort_unless($letter, 404);
        if ($request->boolean('preview') && ! $request->boolean('download')) {
            return response()->view('checkout.surat', [
                'letter' => $letter, 'data' => $letter->snapshot, 'preview' => true,
                'documentTitle' => $type === 'bebas' ? 'Surat Keterangan Bebas Asrama' : 'Surat Keterangan Check-out',
                'isBebas' => $type === 'bebas',
                'downloadUrl' => route('checkout.letter', [$pengajuan, $type, 'download' => 1]),
            ], 200, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
        }
        $headers = ['Cache-Control' => 'private, no-store', 'Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff'];
        $filename = str_replace('/', '-', $letter->nomor_surat).'.pdf';

        return $request->boolean('download') ? Storage::disk('local')->download($letter->file_surat, $filename, $headers)
            : Storage::disk('local')->response($letter->file_surat, $filename, $headers);
    }
}
