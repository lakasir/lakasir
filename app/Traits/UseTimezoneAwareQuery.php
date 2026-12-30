<?php

namespace App\Traits;

use App\Models\Tenants\Profile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

trait UseTimezoneAwareQuery
{
    public function scopeTimezoneBetween(Builder $builder, string $column, array $dates): Builder
    {
        /** @var Carbon $start */
        [$start, $end] = $dates;
        $timezone = Profile::currentTimezone();
        $startDate = Carbon::parse($start)->setTimezone($timezone);
        $endDate = Carbon::parse($end)->setTimezone($timezone);

        return $builder->whereBetween($column, [$startDate, $endDate]);
    }
}
