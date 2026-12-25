<?php

namespace App\Livewire\App\Pos;

use App\Livewire\App\Shift\Concerns\RemindsShift;

/**
 * The cart on phones (app.pos.cart), local-first: lines, member, table, discount, voucher, custom
 * total, note, sales channel and the totals, from the browser's cart (pos.js). From 840px the
 * catalog's pane shows the same partial and this page sends the cashier there.
 */
class Cart extends PosScreen
{
    use RemindsShift;

    public function mount(): void
    {
        $this->redirectWhenShiftClosed();
    }

    public function render()
    {
        return view('livewire.app.pos.cart')->title(__('Cart'));
    }
}
