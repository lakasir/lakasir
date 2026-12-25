<?php

namespace App\Livewire\App\Pos;

/**
 * Payment on phones (app.pos.payment), local-first: sales channel, methods, cash with keypad and
 * quick amounts, QRIS, other methods, credit. Online the browser posts the sale to app.pos.checkout
 * (PosCheckout); offline it is queued. From 840px the catalog's payment modal shows the same partial.
 */
class Payment extends PosScreen
{
    public function mount(): void
    {
        $this->redirectWhenShiftClosed();
    }

    public function render()
    {
        return view('livewire.app.pos.payment')->title(__('Payment'));
    }
}
