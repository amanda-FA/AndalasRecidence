<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bed', function (Blueprint $table) {
            $table->increments('id_bed');
            $table->unsignedInteger('id_kamar');
            $table->unsignedSmallInteger('nomor_bed');
            $table->enum('status_operasional', ['layak', 'perbaikan', 'nonaktif'])->default('layak');
            $table->unique(['id_kamar', 'nomor_bed'], 'uq_bed_kamar_nomor');
            $table->foreign('id_kamar', 'fk_bed_kamar')->references('id_kamar')->on('kamar')
                ->cascadeOnUpdate()->cascadeOnDelete();
        });

        Schema::table('penempatan_kamar', function (Blueprint $table) {
            // Nullable untuk riwayat lama yang nomor bed-nya belum diketahui.
            $table->unsignedInteger('id_bed')->nullable();
            $table->index('id_bed', 'idx_penempatan_bed');
            $table->foreign('id_bed')->references('id_bed')->on('bed')
                ->cascadeOnUpdate()->restrictOnDelete();
        });

        DB::transaction(function () {
            $known = DB::table('penempatan_kamar')->where('nomor_bed', '>', 0)
                ->get(['id_kamar', 'nomor_bed'])->groupBy('id_kamar');
            $rooms = DB::table('kamar')->join('tipe_kamar', 'tipe_kamar.id_tipeKamar', '=', 'kamar.id_tipeKamar')
                ->get(['kamar.id_kamar', 'tipe_kamar.kapasitas']);
            $rows = [];
            foreach ($rooms as $room) {
                $numbers = (int) $room->kapasitas > 0 ? range(1, (int) $room->kapasitas) : [];
                // Pertahankan juga posisi bed riwayat lama di luar kapasitas saat ini.
                $numbers = array_unique([...$numbers, ...($known->get($room->id_kamar)?->pluck('nomor_bed')->all() ?? [])]);
                foreach ($numbers as $number) {
                    $rows[] = ['id_kamar' => $room->id_kamar, 'nomor_bed' => $number, 'status_operasional' => 'layak'];
                }
            }
            foreach (array_chunk($rows, 250) as $chunk) {
                DB::table('bed')->insert($chunk);
            }

            $beds = DB::table('bed')->get(['id_bed', 'id_kamar', 'nomor_bed'])
                ->keyBy(fn ($bed) => $bed->id_kamar.':'.$bed->nomor_bed);
            foreach (DB::table('penempatan_kamar')->where('nomor_bed', '>', 0)->get() as $placement) {
                $bed = $beds->get($placement->id_kamar.':'.$placement->nomor_bed);
                if ($bed) {
                    DB::table('penempatan_kamar')->where('id_penempatan', $placement->id_penempatan)
                        ->update(['id_bed' => $bed->id_bed]);
                }
            }
        });
    }

    public function down(): void
    {
        // Nomor bed lama tetap tersedia bila migrasi ini dibatalkan.
        Schema::table('penempatan_kamar', function (Blueprint $table) {
            $table->dropForeign(['id_bed']);
            $table->dropIndex('idx_penempatan_bed');
            $table->dropColumn('id_bed');
        });
        Schema::dropIfExists('bed');
    }
};
