<?php

namespace Database\Seeders;

use App\Models\Kamar;
use App\Models\PendaftaranHunian;
use App\Models\TipeKamar;
use Database\Seeders\Support\WorkbookSeedData;
use Illuminate\Database\Seeder;
use RuntimeException;

class KamarSeeder extends Seeder
{
    public function run(WorkbookSeedData $source): void
    {
        // Bed diimpor lengkap oleh BedSeeder, sesuai baris Excel.
        Kamar::withoutEvents(function () use ($source) {
            foreach ($source->rows('kamar') as $row) {
                $buildingId = $source->id('gedung', $row['gedung_ref']);
                $typeId = $source->typeId($row['konfigurasi_ref']);
                $room = Kamar::firstOrNew(['id_gedung' => $buildingId, 'nomor_kamar' => $row['nomor_kamar']]);
                $oldTypeId = $room->id_tipeKamar;
                $repairLegacyPrice = $room->exists && $room->tarif <= 0;
                if ($room->exists) {
                    $capacity = (int) TipeKamar::findOrFail($typeId)->kapasitas;
                    $active = $room->penempatanKamars()->where('status_penempatan', 'aktif')->whereNull('tanggal_keluar')->get();
                    if (max($active->count(), (int) $active->max('nomor_bed')) > $capacity) {
                        throw new RuntimeException('Kapasitas Excel lebih kecil dari penempatan aktif: '.$row['gedung_ref'].' / '.$row['nomor_kamar']);
                    }
                } else {
                    $room->status_kamar = $row['status_kamar'];
                }
                $room->fill(['id_tipeKamar' => $typeId, 'lantai' => $row['lantai']])->save();
                if ($repairLegacyPrice) {
                    PendaftaranHunian::where('id_kamar', $room->id_kamar)->where('id_tipeKamar', $oldTypeId)
                        ->update(['id_tipeKamar' => $typeId, 'id_gedung' => $buildingId]);
                }
                $source->remember('kamar', $row['gedung_ref'].'|'.$row['nomor_kamar'], $room->id_kamar);
            }
        });
    }
}
