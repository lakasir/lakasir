<?php

namespace App\Enums;

/**
 * Where a sale came from. Stored as the case value so a typo cannot split the
 * per-channel report into an extra row.
 *
 * A delivery channel's money never reaches the till: the platform settles to
 * the bank days later, minus its fee. The cash drawer skips those sales
 * whatever payment method was picked.
 */
enum SalesChannel: string
{
    case Direct = 'direct';

    case GoFood = 'gofood';

    case ShopeeFood = 'shopeefood';

    case GrabFood = 'grabfood';

    case TikTokShop = 'tiktokshop';

    public function label(): string
    {
        return match ($this) {
            self::Direct => __('Direct sale'),
            self::GoFood => __('GoFood'),
            self::ShopeeFood => __('Shopee Food'),
            self::GrabFood => __('GrabFood'),
            self::TikTokShop => __('TikTok Shop'),
        };
    }

    public function isDelivery(): bool
    {
        return $this !== self::Direct;
    }

    /**
     * @return array<string, string> value => label
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
