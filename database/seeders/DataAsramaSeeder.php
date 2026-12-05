<?php

namespace Database\Seeders;

use Database\Seeders\Support\WorkbookSeedData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Compatibility entry point; housing data now lives in seeders named after each table. */
class DataAsramaSeeder extends Seeder
{
    public function run(WorkbookSeedData $source): void
    {
        Model::withoutEvents(function () use ($source) {
            DB::transaction(function () use ($source) {
                foreach ([JenisClientSeeder::class, GedungSeeder::class, GedungJenisClientSeeder::class,
                    TipeKamarSeeder::class, KamarSeeder::class, BedSeeder::class, FasilitasSeeder::class,
                    TarifHunianSeeder::class] as $seeder) {
                    $this->callWith($seeder, ['source' => $source]);
                }
            });
        });
    }
}
