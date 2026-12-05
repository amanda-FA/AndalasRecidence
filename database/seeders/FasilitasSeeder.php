<?php

namespace Database\Seeders;

use App\Models\Fasilitas;
use Database\Seeders\Support\WorkbookSeedData;
use Illuminate\Database\Seeder;

class FasilitasSeeder extends Seeder
{
    public function seedMaster(WorkbookSeedData $source): void
    {
        $allowed = collect($source->rows('fasilitas_master'))->map(fn ($row) => $row['lingkup'].'|'.mb_strtolower($row['nama_fasilitas']))->all();
        foreach (Fasilitas::pilihan()->get() as $existing) {
            if ($existing->lingkup !== null && ! in_array($existing->lingkup.'|'.mb_strtolower($existing->nama_fasilitas), $allowed, true)) {
                $existing->update(['aktif' => false]);
            }
        }
        foreach ($source->rows('fasilitas_master') as $row) {
            $master = Fasilitas::whereNull('id_gedung')->whereNull('id_kamar')->whereNull('id_fasilitas_acuan')
                ->where('nama_fasilitas', $row['nama_fasilitas'])->where('lingkup', $row['lingkup'])->first() ?? new Fasilitas;
            $master->fill($row)->save();
            $inventory = Fasilitas::whereNull('id_fasilitas_acuan')
                ->whereRaw('LOWER(nama_fasilitas) = ?', [mb_strtolower($row['nama_fasilitas'])]);
            if ($row['lingkup'] === 'kamar') {
                $inventory->whereNotNull('id_kamar');
            } else {
                $inventory->whereNotNull('id_gedung')->whereNull('id_kamar');
            }
            $inventory->update(['id_fasilitas_acuan' => $master->id_fasilitas, 'lingkup' => $row['lingkup']]);
        }
    }

    public function run(WorkbookSeedData $source): void
    {
        $this->seedMaster($source);
        $masters = Fasilitas::pilihan()->get()->keyBy(fn ($item) => $item->lingkup.'|'.$item->nama_fasilitas);
        foreach ($source->rows('fasilitas_terpasang') as $row) {
            $buildingId = $source->id('gedung', $row['gedung_ref']);
            $roomId = $row['nomor_kamar_ref'] !== null ? $source->roomId($row['gedung_ref'], $row['nomor_kamar_ref']) : null;
            $facility = Fasilitas::firstOrNew(['id_gedung' => $buildingId, 'id_kamar' => $roomId, 'nama_fasilitas' => $row['nama_fasilitas']]);
            if (! $facility->exists) {
                $facility->kondisi = $row['kondisi'];
            }
            $facility->fill(['id_fasilitas_acuan' => $masters[$row['lingkup'].'|'.$row['fasilitas_acuan_ref']]->id_fasilitas,
                'lingkup' => $row['lingkup'], 'aktif' => $row['aktif']])->save();
        }
    }
}
