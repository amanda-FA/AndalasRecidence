<?php

namespace Database\Seeders;

use App\Models\Fasilitas;
use App\Models\JenisFasilitas;
use Database\Seeders\Support\WorkbookSeedData;
use Illuminate\Database\Seeder;

class FasilitasSeeder extends Seeder
{
    public function seedMaster(WorkbookSeedData $source): void
    {
        foreach ($source->rows('fasilitas_master') as $row) {
            $master = JenisFasilitas::firstOrNew(['nama_fasilitas' => $row['nama_fasilitas']]);
            if (! $master->exists) {
                $master->fill(['lingkup' => $row['lingkup'], 'aktif' => $row['aktif']])->save();
            }
        }
    }

    public function run(WorkbookSeedData $source): void
    {
        $this->seedMaster($source);
        foreach ($source->rows('fasilitas_terpasang') as $row) {
            $buildingId = $source->id('gedung', $row['gedung_ref']);
            $roomId = $row['nomor_kamar_ref'] !== null ? $source->roomId($row['gedung_ref'], $row['nomor_kamar_ref']) : null;
            $kind = JenisFasilitas::where('nama_fasilitas', $row['fasilitas_acuan_ref'])->firstOrFail();
            // Existing multiple units are never collapsed, expanded or overwritten.
            if (Fasilitas::where('id_jenis_fasilitas', $kind->id_jenis_fasilitas)->where('id_gedung', $roomId ? null : $buildingId)->where('id_kamar', $roomId)->exists()) {
                continue;
            }
            Fasilitas::create(['id_jenis_fasilitas' => $kind->id_jenis_fasilitas, 'id_gedung' => $roomId ? null : $buildingId,
                'id_kamar' => $roomId, 'kondisi' => $row['kondisi'], 'aktif' => $row['aktif'],
                'label_unit' => $row['nama_fasilitas'] === $kind->nama_fasilitas ? null : $row['nama_fasilitas']]);
        }
    }
}
