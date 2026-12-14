<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Do not invent a placement (bed/dates/key handover) to rescue legacy data.
        // Every non-null room must already be preserved in the placement history.
        $unpreserved = DB::table('pendaftaran_hunian as registration')
            ->whereNotNull('registration.id_kamar')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')->from('penempatan_kamar as placement')
                    ->whereColumn('placement.id_pendaftaran', 'registration.id_pendaftaran')
                    ->whereColumn('placement.id_kamar', 'registration.id_kamar');
            })->count();
        if ($unpreserved > 0) {
            throw new RuntimeException('Registration room references require review: '.$unpreserved.' missing matching placements. No data was removed.');
        }

        Schema::table('pendaftaran_hunian', function (Blueprint $table) {
            $table->dropForeign('fk_pendaftaran_kamar');
            $table->dropColumn('id_kamar');
        });
    }

    public function down(): void
    {
        Schema::table('pendaftaran_hunian', function (Blueprint $table) {
            $table->unsignedInteger('id_kamar')->nullable()->after('id_tipeKamar');
            $table->foreign('id_kamar', 'fk_pendaftaran_kamar')->references('id_kamar')->on('kamar')
                ->onUpdate('cascade')->onDelete('restrict');
        });
        // Restore only the redundant value, without changing allocation history.
        DB::table('pendaftaran_hunian')->orderBy('id_pendaftaran')->each(function ($record) {
            $room = DB::table('penempatan_kamar')->where('id_pendaftaran', $record->id_pendaftaran)
                ->orderByDesc('tanggal_masuk')->orderByDesc('id_penempatan')->value('id_kamar');
            DB::table('pendaftaran_hunian')->where('id_pendaftaran', $record->id_pendaftaran)
                ->update(['id_kamar' => $room]);
        });
    }
};
