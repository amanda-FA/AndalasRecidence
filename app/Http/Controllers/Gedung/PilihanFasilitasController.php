<?php

namespace App\Http\Controllers\Gedung;

use App\Http\Controllers\Controller;
use App\Models\JenisFasilitas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PilihanFasilitasController extends Controller
{
    private function validated(Request $request): array
    {
        if (is_string($request->input('nama_fasilitas'))) {
            $request->merge(['nama_fasilitas' => Str::squish($request->input('nama_fasilitas'))]);
        }

        return $request->validate(['nama_fasilitas' => ['required', 'string', 'max:100'], 'lingkup' => ['required', Rule::in(['gedung', 'kamar', 'keduanya'])], 'aktif' => ['sometimes', 'boolean']]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        [$kind, $created] = DB::transaction(function () use ($data) {
            $kind = JenisFasilitas::where('nama_fasilitas', $data['nama_fasilitas'])->lockForUpdate()->first();
            if ($kind) {
                if (! $kind->aktif || ! in_array($kind->lingkup, [$data['lingkup'], 'keduanya'], true)) {
                    throw ValidationException::withMessages(['nama_fasilitas' => 'Nama sudah digunakan. Ubah lingkup/status melalui pengaturan jenis yang ada.']);
                }

                return [$kind, false];
            }

            return [JenisFasilitas::create($data + ['aktif' => true]), true];
        }, 3);

        return response()->json(['id' => $kind->id_jenis_fasilitas, 'name' => $kind->nama_fasilitas, 'message' => $created ? 'Pilihan fasilitas berhasil ditambahkan.' : 'Fasilitas sudah tersedia dan dipilih.'], $created ? 201 : 200);
    }

    public function update(Request $request, JenisFasilitas $jenisFasilitas): JsonResponse
    {
        $data = $this->validated($request);
        $request->validate(['nama_fasilitas' => [Rule::unique('jenis_fasilitas')->ignore($jenisFasilitas->id_jenis_fasilitas, 'id_jenis_fasilitas')]]);
        DB::transaction(fn () => JenisFasilitas::whereKey($jenisFasilitas->id_jenis_fasilitas)->lockForUpdate()->firstOrFail()->update($data), 3);

        return response()->json(['message' => 'Jenis fasilitas diperbarui.']);
    }
}
