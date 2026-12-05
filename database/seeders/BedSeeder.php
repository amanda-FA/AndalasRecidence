<?php

namespace Database\Seeders;

use App\Services\BedInventoryService;
use Database\Seeders\Support\WorkbookSeedData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BedSeeder extends Seeder
{
    public function run(WorkbookSeedData $source): void
    {
        $rows = array_map(fn ($row) => [
            'id_kamar' => $source->roomId($row['gedung_ref'], $row['nomor_kamar_ref']),
            'nomor_bed' => $row['nomor_bed'], 'status_operasional' => $row['status_operasional'],
        ], $source->rows('bed'));
        foreach (array_chunk($rows, 250) as $chunk) {
            // ID dan kondisi operasional bed yang sudah ada tetap dipertahankan.
            DB::table('bed')->insertOrIgnore($chunk);
        }
        app(BedInventoryService::class)->linkKnownPlacements();
    }
}
