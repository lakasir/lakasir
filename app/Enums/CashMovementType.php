<?php

namespace App\Enums;

/**
 * Direction of money moved through the till outside a sale: cash put in
 * (change top-up) or taken out (parking, a gallon of water).
 */
enum CashMovementType: string
{
    case In = 'in';

    case Out = 'out';

    public function label(): string
    {
        return match ($this) {
            self::In => __('Cash in'),
            self::Out => __('Cash out'),
        };
    }
}
