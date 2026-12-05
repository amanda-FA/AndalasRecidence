<?php

use App\Services\HousingMasterDataService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(HousingMasterDataService::class)->alignRoomPrices();
    }

    public function down(): void
    {
        // Keep the existing rooms, official rates, registrations, and payment history intact.
    }
};
