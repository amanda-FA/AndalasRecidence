<?php

namespace Database\Seeders;

use App\Models\Gedung;
use Database\Seeders\Support\WorkbookSeedData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class GedungSeeder extends Seeder
{
    public function run(WorkbookSeedData $source): void
    {
        foreach ($source->rows('gedung') as $row) {
            $building = Gedung::where('nama_gedung', $row['nama_gedung'])->first()
                ?? Gedung::all()->first(fn ($item) => WorkbookSeedData::buildingName($item->nama_gedung) === $row['nama_gedung']);
            $building ??= new Gedung;
            $building->fill($row)->save();
            $source->remember('gedung', $row['nama_gedung'], $building->id_gedung);
            if ($row['foto']) {
                $path = resource_path('images/gedung/'.basename($row['foto']));
                $contents = File::get($path);
                $disk = Storage::disk('public');
                if (! $disk->exists($row['foto']) || hash('sha256', $disk->get($row['foto'])) !== hash('sha256', $contents)) {
                    $disk->put($row['foto'], $contents);
                }
            }
        }
    }
}
