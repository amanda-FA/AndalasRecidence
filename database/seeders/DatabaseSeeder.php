<?php

namespace Database\Seeders;

use Database\Seeders\Support\WorkbookSeedData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(WorkbookSeedData $source): void
    {
        Model::withoutEvents(function () use ($source) {
            DB::transaction(function () use ($source) {
                foreach ([
                    RoleSeeder::class,
                    JenisClientSeeder::class,
                    PenggunaSeeder::class,
                    ClientSeeder::class,
                    GedungSeeder::class,
                    GedungJenisClientSeeder::class,
                    TipeKamarSeeder::class,
                    KamarSeeder::class,
                    BedSeeder::class,
                    FasilitasSeeder::class,
                    JenisBerkasSeeder::class,
                    PeriodePendaftaranSeeder::class,
                    TarifHunianSeeder::class,
                ] as $seeder) {
                    $this->callWith($seeder, ['source' => $source]);
                }
            });
        });
    }
}
