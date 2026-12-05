<?php

namespace App\Http\Controllers\Kerusakan;

use App\Http\Controllers\Controller;
use App\Models\LaporanKerusakan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class RepairEvidenceController extends Controller
{
    public function show(Request $request, LaporanKerusakan $laporan, ?int $riwayat = null)
    {
        $user = $request->user();
        abort_unless($user->hasRole(['Pimpinan', 'GO'])
            || ($user->hasRole(['Client', 'GO']) && $laporan->id_pengguna === $user->id_pengguna)
            || ($user->hasRole('Teknisi') && $laporan->penugasanPerbaikans()->where('aktif', true)->where('id_pengguna', $user->id_pengguna)->exists()), 404);
        $path = $riwayat ? $laporan->riwayatPerbaikans()->whereKey($riwayat)->firstOrFail()->bukti_perbaikan : $laporan->foto;
        abort_unless($path, 404);
        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return Storage::disk($disk)->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
            }
        }
        if (str_starts_with($path, 'images/') && ! str_contains($path, '..') && is_file(public_path($path))) {
            return response()->file(public_path($path), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
        }
        abort(404);
    }
}
