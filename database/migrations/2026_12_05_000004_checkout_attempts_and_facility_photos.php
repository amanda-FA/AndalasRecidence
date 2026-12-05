<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengajuan_checkout', function (Blueprint $table) {
            $table->index('id_penempatan', 'idx_checkout_penempatan');
            $table->dropUnique('uq_pengajuan_penempatan');
        });
        Schema::table('detail_pengecekan', fn (Blueprint $table) => $table->string('file_foto')->nullable());
        foreach (['surat_checkout', 'surat_bebas_asrama'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->json('snapshot')->nullable());
        }
    }

    public function down(): void
    {
        // Riwayat pengajuan ulang tetap dipertahankan; unique lama tidak dipulihkan.
        Schema::table('detail_pengecekan', fn (Blueprint $table) => $table->dropColumn('file_foto'));
        foreach (['surat_checkout', 'surat_bebas_asrama'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('snapshot'));
        }
    }
};
