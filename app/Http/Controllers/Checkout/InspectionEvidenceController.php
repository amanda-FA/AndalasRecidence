<?php

namespace App\Http\Controllers\Checkout;

use App\Http\Controllers\Controller;
use App\Models\Pengecekan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class InspectionEvidenceController extends Controller
{
    public function show(Request $request, Pengecekan $pengecekan, int $detail)
    {
        $user = $request->user();
        $owner = $pengecekan->pengajuanCheckout->penempatanKamar->pendaftaranHunian->client->id_pengguna;
        abort_unless($user->hasRole(['GO', 'General Officer', 'Fasilitator', 'Pimpinan']) || ($user->hasRole('Client') && $owner === $user->id_pengguna), 404);
        $photo = $pengecekan->detailPengecekans()->findOrFail($detail)->file_foto;
        abort_unless($photo && Storage::disk('local')->exists($photo), 404);

        return Storage::disk('local')->response($photo, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
