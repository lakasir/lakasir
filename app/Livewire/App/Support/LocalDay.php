<?php

namespace App\Livewire\App\Support;

use App\Models\Tenants\Profile;
use Illuminate\Support\Carbon;

/**
 * Days as the user sees them. Datetimes are stored in UTC, so a day of a
 * datetime column runs from start() up to, not including, end(). A date column
 * holds a plain date: compare it with a Y-m-d string, never with these bounds.
 */
class LocalDay
{
    public static function timezone(): string
    {
        return Profile::currentTimezone();
    }

    public static function today(): string
    {
        return now(self::timezone())->toDateString();
    }

    public static function start(string $date): Carbon
    {
        return Carbon::parse($date, self::timezone())->startOfDay()->utc();
    }

    public static function end(string $date): Carbon
    {
        return Carbon::parse($date, self::timezone())->startOfDay()->addDay()->utc();
    }
}
