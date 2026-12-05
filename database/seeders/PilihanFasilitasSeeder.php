<?php

namespace Database\Seeders;

use Database\Seeders\Support\WorkbookSeedData;
use Illuminate\Database\Seeder;

/** Compatibility entry point for importing only facility choices from Excel. */
class PilihanFasilitasSeeder extends Seeder
{
    public function run(WorkbookSeedData $source): void
    {
        (new FasilitasSeeder)->seedMaster($source);
    }
}
