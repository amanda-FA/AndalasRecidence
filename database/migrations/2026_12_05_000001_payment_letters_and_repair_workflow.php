<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('laporan_kerusakan', function (Blueprint $table) {
            $table->dateTime('diterima_pada')->nullable();
            $table->dateTime('tanggal_lapor')->change();
            $table->dateTime('tanggal_selesai')->nullable()->change();
        });
        Schema::table('penugasan_perbaikan', function (Blueprint $table) {
            $table->boolean('aktif')->default(true);
            $table->unsignedBigInteger('laporan_aktif_id')->nullable()->unique();
        });
        // Pertahankan penugasan lama sebagai riwayat; hanya penugasan terakhir menjadi penanggung jawab.
        foreach (DB::table('penugasan_perbaikan')->select('id_laporan')->distinct()->pluck('id_laporan') as $id) {
            $latest = DB::table('penugasan_perbaikan')->where('id_laporan', $id)->max('id_perbaikan');
            DB::table('penugasan_perbaikan')->where('id_laporan', $id)->update(['aktif' => false]);
            DB::table('penugasan_perbaikan')->where('id_perbaikan', $latest)->update(['aktif' => true, 'laporan_aktif_id' => $id]);
        }
        Schema::table('riwayat_perbaikan', function (Blueprint $table) {
            $table->boolean('otomatis')->default(false);
        });
        Schema::create('repair_dispatch_locks', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
        });
        DB::table('repair_dispatch_locks')->insert(['id' => 1]);
        Schema::create('surat_pembayaran', function (Blueprint $table) {
            $table->id('id_surat');
            $table->unsignedInteger('id_pendaftaran');
            $table->foreign('id_pendaftaran')->references('id_pendaftaran')->on('pendaftaran_hunian')->restrictOnDelete();
            $table->string('nomor_surat')->unique();
            $table->string('fingerprint', 64)->unique();
            $table->boolean('sandbox')->default(false);
            $table->json('snapshot');
            $table->string('file_surat');
            $table->dateTime('tanggal_terbit');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('surat_pembayaran');
        Schema::dropIfExists('repair_dispatch_locks');
        Schema::table('riwayat_perbaikan', fn (Blueprint $table) => $table->dropColumn('otomatis'));
        Schema::table('penugasan_perbaikan', function (Blueprint $table) {
            $table->dropUnique(['laporan_aktif_id']);
            $table->dropColumn(['aktif', 'laporan_aktif_id']);
        });
        Schema::table('laporan_kerusakan', fn (Blueprint $table) => $table->dropColumn('diterima_pada'));
    }
};
