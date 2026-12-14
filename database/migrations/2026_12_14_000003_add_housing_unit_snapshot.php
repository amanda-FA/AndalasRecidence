<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Legacy transactions do not store their original unit. Never infer it
        // from the current mutable tariff master, category, or date interval.
        Schema::table('pendaftaran_hunian', fn (Blueprint $table) => $table->enum('satuan_hunian', ['hari', 'bulan', 'tahun'])->nullable());
    }

    public function down(): void
    {
        Schema::table('pendaftaran_hunian', fn (Blueprint $table) => $table->dropColumn('satuan_hunian'));
    }
};
