<?php

namespace Database\Seeders;

use App\Models\TarifHunian;
use Database\Seeders\Support\WorkbookSeedData;
use Illuminate\Database\Seeder;

class TarifHunianSeeder extends Seeder
{
    public function run(WorkbookSeedData $source): void
    {
        foreach ($source->rows('tarif_hunian') as $row) {
            TarifHunian::updateOrCreate([
                'id_gedung' => $source->id('gedung', $row['gedung_ref']),
                'id_tipeKamar' => $source->typeId($row['konfigurasi_ref']),
                'kategori_tarif' => $row['kategori_tarif'], 'satuan_tarif' => $row['satuan_tarif'],
            ], ['nominal' => $row['nominal']]);
        }
    }
}
