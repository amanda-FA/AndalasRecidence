<?php

namespace Database\Seeders;

use App\Models\Gedung;
use Database\Seeders\Support\WorkbookSeedData;
use Illuminate\Database\Seeder;

class GedungJenisClientSeeder extends Seeder
{
    public function run(WorkbookSeedData $source): void
    {
        $groups = collect($source->rows('gedung_jenis_client'))->groupBy('gedung_ref');
        foreach ($source->rows('gedung') as $row) {
            Gedung::findOrFail($source->id('gedung', $row['nama_gedung']))->eligibleJenisClients()->sync(
                $groups->get($row['nama_gedung'], collect())->map(fn ($choice) => $source->id('jenis_client', $choice['jenis_client_ref']))->all()
            );
        }
    }
}
