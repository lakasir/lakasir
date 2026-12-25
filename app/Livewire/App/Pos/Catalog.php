<?php

namespace App\Livewire\App\Pos;

use App\Livewire\App\Pos\Concerns\PrintsReceipts;
use App\Livewire\App\Shift\Concerns\RemindsShift;

/**
 * POS catalog (app.pos), local-first: search by name / SKU / barcode, category chips, product sheet,
 * keyboard-wedge and camera scans, all from the browser's snapshot (pos.js). From 840px the page also
 * holds the cart pane and the payment / success modal (?pay=1, ?pay=1&sale=REF). Online and offline
 * render the same markup.
 */
class Catalog extends PosScreen
{
    use PrintsReceipts;
    use RemindsShift;

    public function mount(): void
    {
        $this->redirectWhenShiftClosed();
    }

    public function render()
    {
        return view('livewire.app.pos.catalog')->title(__('Cashier'));
    }
}
