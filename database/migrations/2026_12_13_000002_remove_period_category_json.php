<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('periode_pendaftaran', 'kategori_client')) {
            return;
        }

        foreach (DB::table('periode_pendaftaran')->select('id_periode', 'kategori_client')->orderBy('id_periode')->cursor() as $period) {
            if ($period->kategori_client === null) {
                continue; // The previous model treated SQL NULL as both Maba categories.
            }
            try {
                $categories = json_decode($period->kategori_client, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                throw new RuntimeException('Historical period categories require review before column removal.', 0, $exception);
            }
            if (! is_array($categories) || ! array_is_list($categories)) {
                throw new RuntimeException('Historical period categories require review before column removal.');
            }
            sort($categories);
            if ($categories !== ['kipk', 'reguler']) {
                throw new RuntimeException('Historical category-specific periods require review before column removal.');
            }
        }

        Schema::table('periode_pendaftaran', function (Blueprint $table) {
            $table->dropColumn('kategori_client');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('periode_pendaftaran', 'kategori_client')) {
            return;
        }
        Schema::table('periode_pendaftaran', function (Blueprint $table) {
            $table->json('kategori_client')->nullable();
        });
        DB::table('periode_pendaftaran')->update(['kategori_client' => json_encode(['kipk', 'reguler'])]);
    }
};
