<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gedung', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('jumlah_kamar')->nullable();
            $table->string('lokasi_pengambilan_kunci', 255)->nullable();
        });
        Schema::table('tipe_kamar', function (Blueprint $table) {
            $table->string('satuan_tarif', 20)->default('tahun');
        });
        Schema::table('pendaftaran_hunian', function (Blueprint $table) {
            $table->unsignedInteger('id_gedung')->nullable();
            $table->foreign('id_gedung')->references('id_gedung')->on('gedung')->restrictOnDelete();
        });
        foreach (DB::table('gedung')->get() as $building) {
            $gender = null;
            if (preg_match('/\(([A-H])\)/i', $building->nama_gedung, $match)) {
                $gender = strtoupper($match[1]) <= 'E' ? 'putri' : 'putra';
            } elseif (preg_match('/nakes|asn/i', $building->nama_gedung)) {
                $gender = 'campuran';
            } elseif ($building->jenis_penghuni === 'tamu') {
                $gender = 'campuran';
            }
            DB::table('gedung')->where('id_gedung', $building->id_gedung)->update([
                'jenis_penghuni' => $gender ?? $building->jenis_penghuni,
                'jumlah_kamar' => DB::table('kamar')->where('id_gedung', $building->id_gedung)->count(),
            ]);
        }
        foreach (DB::table('tipe_kamar')->get() as $type) {
            $name = $type->nama_tipe;
            if (preg_match('/^(Umum VIP|Premium|Medium|Standar|Umum)\b/i', $name, $match)) {
                $canonical = strtolower($match[1]) === 'umum vip' ? 'Umum VIP' : ucfirst(strtolower($match[1]));
                DB::table('tipe_kamar')->where('id_tipeKamar', $type->id_tipeKamar)->update([
                    'nama_tipe' => $canonical,
                    'satuan_tarif' => str_starts_with($canonical, 'Umum') ? 'hari' : (stripos($name, 'keluarga') !== false ? 'bulan' : 'tahun'),
                ]);
            }
        }
        foreach (DB::table('pendaftaran_hunian')->whereNotNull('id_kamar')->get(['id_pendaftaran', 'id_kamar']) as $record) {
            DB::table('pendaftaran_hunian')->where('id_pendaftaran', $record->id_pendaftaran)->update([
                'id_gedung' => DB::table('kamar')->where('id_kamar', $record->id_kamar)->value('id_gedung'),
            ]);
        }
        foreach (['Fotocopy KTP' => 'KTP', 'Fotokopi KTP' => 'KTP', 'Fotocopy Kartu Keluarga' => 'Kartu Keluarga (KK)', 'Fotokopi KK' => 'Kartu Keluarga (KK)'] as $old => $new) {
            $target = DB::table('jenis_berkas')->where('nama_berkas', $new)->value('id_jenis_berkas');
            foreach (DB::table('jenis_berkas')->where('nama_berkas', $old)->get() as $type) {
                if ($target) {
                    DB::table('berkas_pendaftaran')->where('id_jenis_berkas', $type->id_jenis_berkas)->update(['id_jenis_berkas' => $target]);
                    DB::table('jenis_berkas')->where('id_jenis_berkas', $type->id_jenis_berkas)->delete();
                } else {
                    DB::table('jenis_berkas')->where('id_jenis_berkas', $type->id_jenis_berkas)->update(['nama_berkas' => $new]);
                    $target = $type->id_jenis_berkas;
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('pendaftaran_hunian', function (Blueprint $table) {
            $table->dropForeign(['id_gedung']);
            $table->dropColumn('id_gedung');
        });
        Schema::table('tipe_kamar', fn (Blueprint $table) => $table->dropColumn('satuan_tarif'));
        Schema::table('gedung', fn (Blueprint $table) => $table->dropColumn(['latitude', 'longitude', 'jumlah_kamar', 'lokasi_pengambilan_kunci']));
    }
};
