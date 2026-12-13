<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penerima_kipk_periode', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('id_periode');
            $table->string('nim', 50);
            $table->string('nama', 150);
            $table->timestamps();

            $table->unique(['id_periode', 'nim'], 'uq_kipk_periode_nim');
            $table->foreign('id_periode', 'fk_kipk_periode')
                ->references('id_periode')
                ->on('periode_pendaftaran')
                ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penerima_kipk_periode');
    }
};
