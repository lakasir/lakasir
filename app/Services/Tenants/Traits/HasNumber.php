<?php

namespace App\Services\Tenants\Traits;

use App\Models\Tenants\Profile;

trait HasNumber
{
    public function generateNumber($prefix, $length = 8): string
    {
        $today = now(Profile::currentTimezone())->startOfDay();
        $date = $today->format('Ymd');

        $lastIdOfToday = (int) $this->model::query()
            ->where('created_at', '>=', $today->copy()->utc())
            ->where('created_at', '<', $today->copy()->addDay()->utc())
            ->max('id');
        $sequentialNumber = str_pad((string) ($lastIdOfToday + 1), $length, '0', STR_PAD_LEFT);

        return $prefix.'-'.$date.$sequentialNumber;
    }
}
