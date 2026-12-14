<?php

namespace Database\Seeders;

use App\Models\PeriodePendaftaran;
use Database\Seeders\Support\WorkbookSeedData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;

class PeriodePendaftaranSeeder extends Seeder
{
    public function run(WorkbookSeedData $source): void
    {
        foreach ($source->rows('periode_pendaftaran') as $row) {
            $attributes = Arr::only($row, ['nama_periode', 'tahun_akademik', 'tanggal_buka', 'tanggal_tutup', 'status']);
            PeriodePendaftaran::updateOrCreate(Arr::only($attributes, ['nama_periode', 'tahun_akademik']), $attributes);
        }
    }
}
