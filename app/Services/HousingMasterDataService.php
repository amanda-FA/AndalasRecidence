<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class HousingMasterDataService
{
    /** Keep each building's existing official per-person price visible in its room configuration. */
    public function alignRoomPrices(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasColumn('tipe_kamar', 'tarif')) return;
        DB::transaction(function () {
            $groups = DB::table('kamar')->select('id_gedung', 'id_tipeKamar')->distinct()->get();
            foreach ($groups as $group) {
                $type = DB::table('tipe_kamar')->where('id_tipeKamar', $group->id_tipeKamar)->first();
                $unit = $type->satuan_tarif ?? 'tahun';
                $category = str_starts_with($type->nama_tipe, 'Umum') ? 'umum' : ($unit === 'bulan' ? 'asn' : 'mahasiswa');
                $rate = DB::table('tarif_hunian')->where('id_gedung', $group->id_gedung)->where('id_tipeKamar', $type->id_tipeKamar)
                    ->where('kategori_tarif', $category)->where('satuan_tarif', ['tahun' => 'tahun_orang', 'bulan' => 'bulan_orang', 'hari' => 'hari'][$unit])->value('nominal');
                if (! $rate || (float) $rate === (float) $type->tarif) {
                    continue;
                }
                $newId = DB::table('tipe_kamar')->insertGetId([
                    'nama_tipe' => $type->nama_tipe, 'kapasitas' => $type->kapasitas, 'tarif' => $rate,
                    'satuan_tarif' => $unit, 'deskripsi' => $type->deskripsi,
                ], 'id_tipeKamar');
                DB::table('kamar')->where('id_gedung', $group->id_gedung)->where('id_tipeKamar', $type->id_tipeKamar)->update(['id_tipeKamar' => $newId]);
                DB::table('tarif_hunian')->where('id_gedung', $group->id_gedung)->where('id_tipeKamar', $type->id_tipeKamar)->update(['id_tipeKamar' => $newId]);
                DB::table('pendaftaran_hunian')->where('id_gedung', $group->id_gedung)->where('id_tipeKamar', $type->id_tipeKamar)->update(['id_tipeKamar' => $newId]);
            }
        });
    }
}
