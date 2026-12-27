<?php

namespace App\Services\Tenants\Traits;

use App\Models\Tenants\Profile;
use Illuminate\Support\Carbon;

trait ReportPeriod
{
    /**
     * The chosen days in the user's time zone: from the start of the first day
     * up to, not including, the start of the day after the last one. A missing
     * date means today.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: Carbon, 1: Carbon}
     */
    private function period(array $data): array
    {
        $timezone = Profile::currentTimezone();
        $today = now($timezone)->toDateString();

        return [
            Carbon::parse($data['start_date'] ?? $today, $timezone)->startOfDay(),
            Carbon::parse($data['end_date'] ?? $today, $timezone)->startOfDay()->addDay(),
        ];
    }
}
