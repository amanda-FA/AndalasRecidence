<?php

namespace Tests\Support;

use App\Models\Fasilitas;
use App\Models\JenisFasilitas;

class FacilityFixture
{
    public static function create(array $attributes): Fasilitas
    {
        $scope = ! empty($attributes['id_kamar']) ? 'kamar' : 'gedung';
        $name = $attributes['nama_fasilitas'] ?? 'Fasilitas Uji';
        $kind = isset($attributes['id_jenis_fasilitas']) ? JenisFasilitas::findOrFail($attributes['id_jenis_fasilitas'])
            : (isset($attributes['id_fasilitas_acuan']) ? JenisFasilitas::findOrFail($attributes['id_fasilitas_acuan'])
            : JenisFasilitas::firstOrCreate(['nama_fasilitas' => $name], ['lingkup' => $scope, 'aktif' => true]));
        unset($attributes['nama_fasilitas'], $attributes['id_fasilitas_acuan'], $attributes['lingkup']);
        if ($scope === 'kamar') {
            $attributes['id_gedung'] = null;
        }

        return Fasilitas::create($attributes + ['id_jenis_fasilitas' => $kind->id_jenis_fasilitas]);
    }
}
