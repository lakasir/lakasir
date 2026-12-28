<?php

namespace App\Constants;

use Sheenazien8\Konstantiq\ConstanstAbstraction;

class StockType extends ConstanstAbstraction
{
    public const in = 'in';

    public const manufacture = 'manufacture';

    public const repack = 'repack';

    /**
     * What a stock entry can be saved as. Manufacture and repack are no longer
     * offered; an entry that has another type already keeps it.
     *
     * @return array<string, string>
     */
    public static function choices(?string $current = null): array
    {
        return [
            self::in => __('In'),
            ...($current === null || $current === self::in ? [] : [$current => __(ucfirst($current))]),
        ];
    }
}
