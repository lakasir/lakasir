<?php

namespace App\Services\Tenants;

use App\Enums\SalesChannel;
use App\Models\Tenants\Setting;

/**
 * The platform cut of a delivery channel, per shop: a percentage of the order,
 * a fixed fee per order, and the VAT charged on the commission. Settings are
 * plain Setting keys, so no table of their own.
 *
 * Unset means zero: the cashier types the fee instead of inheriting a rate the
 * shop never agreed to.
 */
class ChannelFeeSettings
{
    public const PPN_KEY = 'channel_fee_ppn';

    public static function percentKey(SalesChannel $channel): string
    {
        return 'channel_fee_'.$channel->value.'_percent';
    }

    public static function fixedKey(SalesChannel $channel): string
    {
        return 'channel_fee_'.$channel->value.'_fixed';
    }

    public function percent(SalesChannel $channel): float
    {
        return max(0.0, (float) Setting::get(self::percentKey($channel), 0));
    }

    public function fixed(SalesChannel $channel): float
    {
        return max(0.0, (float) Setting::get(self::fixedKey($channel), 0));
    }

    public function ppn(): float
    {
        return max(0.0, (float) Setting::get(self::PPN_KEY, 0));
    }

    /**
     * percent + fixed + VAT on the percentage, rounded once.
     * A null percent/fixed falls back to the shop's setting.
     */
    public function feeFor(SalesChannel $channel, float $base, ?float $percent = null, ?float $fixed = null): float
    {
        if (! $channel->isDelivery()) {
            return 0.0;
        }

        $percent ??= $this->percent($channel);
        $fixed ??= $this->fixed($channel);

        return round($base * $percent / 100 * (1 + $this->ppn() / 100) + $fixed, 2);
    }
}
