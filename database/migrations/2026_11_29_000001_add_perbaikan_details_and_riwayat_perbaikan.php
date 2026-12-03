<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('penugasan_perbaikan', function (Blueprint $table) {
            $table->string('spesialisasi', 100)->nullable()->after('id_laporan');
            $table->string('wilayah_tugas', 150)->nullable()->after('spesialisasi');
            $table->text('catatan')->nullable()->after('alamat_asal');
            $table->string('alasan_tertunda', 500)->nullable()->after('catatan');
            $table->string('bukti_perbaikan', 255)->nullable()->after('alasan_tertunda');
            $table->dateTime('waktu_penugasan')->nullable()->after('bukti_perbaikan');
            $table->dateTime('waktu_perubahan')->nullable()->after('waktu_penugasan');
        });

        Schema::create('riwayat_perbaikan', function (Blueprint $table) {
            $table->increments('id_riwayat');
            $table->unsignedInteger('id_laporan');
            $table->unsignedInteger('id_pengguna')->nullable();
            $table->string('status_perbaikan', 30);
            $table->text('catatan')->nullable();
            $table->string('alasan_tertunda', 500)->nullable();
            $table->string('bukti_perbaikan', 255)->nullable();
            $table->dateTime('waktu_perubahan');

            $table->foreign('id_laporan', 'fk_riwayat_perbaikan_laporan')
                ->references('id_laporan')->on('laporan_kerusakan')
                ->onUpdate('cascade')
                ->onDelete('cascade');

            $table->foreign('id_pengguna', 'fk_riwayat_perbaikan_pengguna')
                ->references('id_pengguna')->on('pengguna')
                ->onUpdate('cascade')
                ->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('riwayat_perbaikan');

        Schema::table('penugasan_perbaikan', function (Blueprint $table) {
            $table->dropColumn([
                'spesialisasi',
                'wilayah_tugas',
                'catatan',
                'alasan_tertunda',
                'bukti_perbaikan',
                'waktu_penugasan',
                'waktu_perubahan',
            ]);
        });
    }
};
