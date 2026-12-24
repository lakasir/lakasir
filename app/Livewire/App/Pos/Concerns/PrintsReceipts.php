<?php

namespace App\Livewire\App\Pos\Concerns;

use App\Services\MobileApp\Pos\PosReceipts;
use Livewire\Attributes\Locked;

/**
 * Print a receipt or a shift report. The view includes livewire.app.pos.partials.print,
 * whose window.appPosPrint(kind, id) sends ESC/POS rows to the USB / Bluetooth printer
 * set on the printer setting (resources/js/printer.js), else renders the print area and
 * opens the browser print dialog.
 */
trait PrintsReceipts
{
    #[Locked]
    public ?int $printSellingId = null;

    #[Locked]
    public ?int $printCashDrawerId = null;

    public function printReceipt(int $sellingId): void
    {
        if (! app(PosReceipts::class)->printable($sellingId)) {
            $this->toastError(__("Couldn't load the receipt"));

            return;
        }

        $this->printCashDrawerId = null;
        $this->printSellingId = $sellingId;
        $this->dispatch('app-pos-print');
    }

    public function printShiftReport(int $cashDrawerId): void
    {
        if (! PosReceipts::canReadShiftReport()) {
            $this->toastError(__("Couldn't load the shift report"));

            return;
        }

        $this->printSellingId = null;
        $this->printCashDrawerId = $cashDrawerId;
        $this->dispatch('app-pos-print');
    }

    /**
     * @return list<array<string, string>>|null
     */
    public function escposReceipt(int $sellingId): ?array
    {
        return app(PosReceipts::class)->escposReceipt($sellingId);
    }

    /**
     * @return list<array<string, string>>|null
     */
    public function escposShiftReport(int $cashDrawerId): ?array
    {
        return app(PosReceipts::class)->escposShiftReport($cashDrawerId);
    }
}
