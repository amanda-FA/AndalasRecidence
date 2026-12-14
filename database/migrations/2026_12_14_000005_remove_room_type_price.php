<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $units = ['hari' => 'hari', 'bulan' => 'bulan_orang', 'tahun' => 'tahun_orang'];
        $rates = DB::table('tarif_hunian')->get();
        foreach ($rates as $rate) {
            if ($rate->nominal <= 0 || ! in_array($rate->kategori_tarif, ['mahasiswa', 'umum'], true) || ! in_array($rate->satuan_tarif, array_values($units), true)) {
                throw new RuntimeException('Official housing rates require review before removing type prices.');
            }
        }
        foreach (DB::table('tipe_kamar')->get() as $type) {
            $unit = $units[$type->satuan_tarif] ?? null;
            if (! $unit) {
                throw new RuntimeException('Unknown legacy housing unit: '.$type->id_tipeKamar);
            }
            $official = $rates->where('id_tipeKamar', $type->id_tipeKamar)->where('satuan_tarif', $unit);
            // Multiple official categories can legitimately have different prices.
            // The old base price must nevertheless be represented, not discarded.
            if ($type->tarif > 0 && ! $official->contains(fn ($r) => (string) $r->nominal === (string) $type->tarif)) {
                throw new RuntimeException('Unrepresented or conflicting legacy price requires review for type '.$type->id_tipeKamar);
            }
            foreach (DB::table('kamar')->where('id_tipeKamar', $type->id_tipeKamar)->distinct()->pluck('id_gedung') as $building) {
                if (! $official->contains('id_gedung', $building)) {
                    throw new RuntimeException('Missing official rate requires review for building/type '.$building.'/'.$type->id_tipeKamar);
                }
            }
        }
        // No prices, type IDs, invoices, snapshots or allocation rows are rewritten.
        Schema::table('tipe_kamar', fn (Blueprint $table) => $table->dropColumn('tarif'));
    }

    public function down(): void
    {
        throw new RuntimeException('Restore a verified backup to recover legacy type prices; one type can have multiple official rates.');
    }
};
