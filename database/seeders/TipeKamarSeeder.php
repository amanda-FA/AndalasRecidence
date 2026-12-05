<?php

namespace Database\Seeders;

use App\Models\TipeKamar;
use Database\Seeders\Support\WorkbookSeedData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;

class TipeKamarSeeder extends Seeder
{
    public function run(WorkbookSeedData $source): void
    {
        $used = [];
        foreach ($source->rows('tipe_kamar') as $row) {
            $type = $source->findType($row, $used) ?? new TipeKamar;
            $type->fill(Arr::only($row, ['nama_tipe', 'kapasitas', 'tarif', 'satuan_tarif', 'deskripsi']))->save();
            $used[] = $type->id_tipeKamar;
            $source->remember('tipe_kamar', $row['konfigurasi_ref'], $type->id_tipeKamar);
        }
    }
}
