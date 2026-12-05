<?php

namespace Database\Seeders;

use App\Models\JenisBerkas;
use Database\Seeders\Support\WorkbookSeedData;
use Illuminate\Database\Seeder;

class JenisBerkasSeeder extends Seeder
{
    public function run(WorkbookSeedData $source): void
    {
        foreach ($source->rows('jenis_berkas') as $row) {
            JenisBerkas::firstOrCreate($row);
        }
    }
}
