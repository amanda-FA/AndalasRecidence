<?php

namespace App\Services;

use Carbon\Carbon;

class HousingScheduleService
{
    public function endDate(string $start, ?string $unit = 'tahun', int $days = 1): string
    {
        $date = Carbon::parse($start);

        return match ($unit) {
            'hari' => $date->addDays(max(1, $days))->toDateString(),
            'bulan' => $date->addMonthNoOverflow()->toDateString(),
            default => $date->addYearNoOverflow()->toDateString(),
        };
    }
}
