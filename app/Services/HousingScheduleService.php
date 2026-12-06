<?php

namespace App\Services;

use Carbon\Carbon;

class HousingScheduleService
{
    public function endDate(string $start, ?string $unit = 'tahun'): string
    {
        $date = Carbon::parse($start);

        return match ($unit) {
            'hari' => $date->addDay()->toDateString(),
            'bulan' => $date->addMonthNoOverflow()->toDateString(),
            default => $date->addYearNoOverflow()->toDateString(),
        };
    }
}
