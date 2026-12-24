<?php

namespace App\Livewire\App\Purchasings;

use App\Constants\PurchasingStatus;
use App\Models\Tenants\Profile;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class PurchasingPresenter
{
    public static function statusColor(?string $status): string
    {
        return match ($status) {
            PurchasingStatus::reviewing => 'warning',
            PurchasingStatus::approved => 'success',
            default => 'gray',
        };
    }

    public static function statusLabel(?string $status): string
    {
        return __(ucfirst((string) $status));
    }

    public static function paymentColor(bool $paid): string
    {
        return $paid ? 'success' : 'gray';
    }

    public static function paymentLabel(bool $paid): string
    {
        return $paid ? __('Paid') : __('Unpaid');
    }

    /**
     * @return array<string, string>
     */
    public static function statusOptions(bool $canApprove = true): array
    {
        return collect(PurchasingStatus::all()->keys())
            ->filter(fn (string $status) => $status !== PurchasingStatus::approved || $canApprove)
            ->mapWithKeys(fn (string $status) => [$status => self::statusLabel($status)])
            ->all();
    }

    public static function date(mixed $value): string
    {
        if (! $value) {
            return '—';
        }

        return Carbon::parse($value)->translatedFormat('d M Y');
    }

    public static function dateTime(mixed $value): string
    {
        if (! $value) {
            return '—';
        }

        $date = $value instanceof CarbonInterface ? $value : Carbon::parse($value);

        return $date->copy()->setTimezone(Profile::get()->timezone ?: config('app.timezone'))->translatedFormat('d M Y H:i');
    }
}
