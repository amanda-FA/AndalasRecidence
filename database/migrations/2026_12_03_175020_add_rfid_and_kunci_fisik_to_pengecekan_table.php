
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengecekan', function (Blueprint $table) {
            $table->string('rfid_valid', 20)->nullable()->after('catatan');
            $table->string('kunci_fisik', 20)->nullable()->after('rfid_valid');
        });
    }

    public function down(): void
    {
        Schema::table('pengecekan', function (Blueprint $table) {
            $table->dropColumn(['rfid_valid', 'kunci_fisik']);
        });
    }
};
