<?php

namespace App\Filament\Tenant\Pages\POS\Concerns;

/**
 * Cart UI and order-level fields: line editor, order discount, voucher, member,
 * friend price (custom total), order note, clear cart, inline validation.
 * Views: pos/cart/*.
 *
 * Owner: cart area. Writes $this->order (see InteractsWithCart) and the cart
 * lines through InteractsWithCart's methods.
 */
trait EditsOrder
{
    public function mountOrder(): void
    {
        //
    }
}
