<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const HANDOVER = ['jadwal_kunci_mulai', 'jadwal_kunci_selesai', 'lokasi_kunci', 'penanggung_jawab', 'kontak_penanggung_jawab'];

    public function up(): void
    {
        $updates = [];
        foreach (DB::table('pendaftaran_hunian')->orderBy('id_pendaftaran')->get() as $registration) {
            $source = array_filter(array_intersect_key((array) $registration, array_flip(self::HANDOVER)),
                fn ($value) => $value !== null && $value !== '');
            if (! $source) continue;
            $placements = DB::table('penempatan_kamar')->where('id_pendaftaran', $registration->id_pendaftaran)->get();
            $compatible = $placements->filter(function ($placement) use ($source) {
                foreach ($source as $key => $value) {
                    if ($placement->$key !== null && $placement->$key !== '' && (string) $placement->$key !== (string) $value) return false;
                }
                return true;
            });
            if ($compatible->count() !== 1) {
                throw new RuntimeException('Handover history requires review for registration '.$registration->id_pendaftaran.'. No data removed.');
            }
            $placement = $compatible->first();
            $fill = [];
            foreach ($source as $key => $value) {
                if ($placement->$key === null || $placement->$key === '') $fill[$key] = $value;
            }
            if ($fill) $updates[$placement->id_penempatan] = $fill;
        }
        // Do not fabricate historical GO completion/exit dates for legacy records.
        $unfinished = DB::table('penempatan_kamar as p')->join('pengajuan_checkout as c', 'c.id_penempatan', '=', 'p.id_penempatan')
            ->join('pengecekan as i', 'i.id_pengajuan', '=', 'c.id_pengajuan')
            ->where('i.status_verifikasi', 'selesai')->where('p.status_penempatan', 'aktif')->exists();
        if ($unfinished) throw new RuntimeException('Completed GO inspections with active legacy placements require review. No exit dates changed.');
        DB::transaction(function () use ($updates) {
            foreach ($updates as $id => $fill) DB::table('penempatan_kamar')->where('id_penempatan', $id)->update($fill);
        });
        Schema::table('pendaftaran_hunian', function (Blueprint $table) {
            $table->renameColumn('tanggal_masuk', 'rencana_masuk');
        });
        Schema::table('penempatan_kamar', function (Blueprint $table) {
            $table->renameColumn('rencana_keluar', 'batas_akhir_hunian');
        });
        Schema::table('pendaftaran_hunian', fn (Blueprint $table) => $table->dropColumn(self::HANDOVER));
    }

    public function down(): void
    {
        Schema::table('pendaftaran_hunian', function (Blueprint $table) {
            $table->dateTime('jadwal_kunci_mulai')->nullable();
            $table->dateTime('jadwal_kunci_selesai')->nullable();
            $table->string('lokasi_kunci')->nullable();
            $table->string('penanggung_jawab', 150)->nullable();
            $table->string('kontak_penanggung_jawab', 30)->nullable();
            $table->renameColumn('rencana_masuk', 'tanggal_masuk');
        });
        Schema::table('penempatan_kamar', fn (Blueprint $table) => $table->renameColumn('batas_akhir_hunian', 'rencana_keluar'));
        // No reconstruction of overwritten Client plans or redundant key history.
    }
};
