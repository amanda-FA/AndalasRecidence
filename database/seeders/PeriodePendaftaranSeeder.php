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
            PeriodePendaftaran::updateOrCreate(Arr::only($row, ['nama_periode', 'tahun_akademik']), $row);
        }
    }
}
