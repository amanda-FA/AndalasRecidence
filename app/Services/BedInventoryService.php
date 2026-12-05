<?php

namespace App\Services;

use App\Models\Bed;
use App\Models\Kamar;
use Illuminate\Support\Facades\DB;

class BedInventoryService
{
    public function syncRoom(Kamar $room): void
    {
        DB::transaction(function () use ($room) {
            $room = Kamar::with('tipeKamar')->whereKey($room->id_kamar)->lockForUpdate()->firstOrFail();
            $capacity = (int) ($room->getRelation('tipeKamar')?->kapasitas ?? 0);
            $numbers = $capacity > 0 ? range(1, $capacity) : [];
            $known = $room->penempatanKamars()->where('nomor_bed', '>', 0)->pluck('nomor_bed')->all();
            $rows = array_map(fn ($number) => [
                'id_kamar' => $room->id_kamar, 'nomor_bed' => $number, 'status_operasional' => 'layak',
            ], array_unique([...$numbers, ...$known]));
            if ($rows) {
                Bed::insertOrIgnore($rows);
            }
            // Bed lama tetap disimpan. Penempatan hanya memakai bed dalam kapasitas saat ini.
        });
    }

    public function linkKnownPlacements(): void
    {
        DB::table('penempatan_kamar')->whereNull('id_bed')->where('nomor_bed', '>', 0)
            ->orderBy('id_penempatan')->chunkById(100, function ($placements) {
                foreach ($placements as $placement) {
                    $bedId = DB::table('bed')->where('id_kamar', $placement->id_kamar)
                        ->where('nomor_bed', $placement->nomor_bed)->value('id_bed');
                    if ($bedId) {
                        DB::table('penempatan_kamar')->where('id_penempatan', $placement->id_penempatan)
                            ->whereNull('id_bed')->update(['id_bed' => $bedId]);
                    }
                }
            }, 'id_penempatan');
    }
}
