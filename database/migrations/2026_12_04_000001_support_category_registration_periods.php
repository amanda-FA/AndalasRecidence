<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pendaftaran_hunian', function (Blueprint $table) {
            $table->unsignedInteger('id_periode')->nullable()->change();
        });
        Schema::table('periode_pendaftaran', function (Blueprint $table) {
            $table->json('kategori_client')->nullable();
        });
        DB::table('periode_pendaftaran')->update(['kategori_client' => json_encode(['kipk', 'reguler'])]);
        // Format tahun tunggal yang lama diperluas tanpa menghapus periode/pendaftar.
        foreach (DB::table('periode_pendaftaran')->get(['id_periode', 'tahun_akademik']) as $periode) {
            if (preg_match('/\A([0-9]{4})\z/', trim($periode->tahun_akademik), $matches)) {
                DB::table('periode_pendaftaran')->where('id_periode', $periode->id_periode)
                    ->update(['tahun_akademik' => $matches[1].'/'.((int) $matches[1] + 1)]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('periode_pendaftaran', fn (Blueprint $table) => $table->dropColumn('kategori_client'));
        // Pendaftaran tanpa periode tetap dipertahankan ketika rollback.
        if (! DB::table('pendaftaran_hunian')->whereNull('id_periode')->exists()) {
            Schema::table('pendaftaran_hunian', fn (Blueprint $table) => $table->unsignedInteger('id_periode')->nullable(false)->change());
        }
    }
};
