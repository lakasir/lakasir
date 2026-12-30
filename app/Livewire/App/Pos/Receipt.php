<?php

namespace App\Livewire\App\Pos;

use App\Livewire\App\Pos\Concerns\PrintsReceipts;
use App\Models\Tenants\Selling;
use App\Services\MobileApp\Pos\PosReceipts;
use Livewire\Attributes\Computed;

/**
 * A sale's receipt from the POS history (POS v2 BrowsesHistory detail) with reprint.
 * Any sale with read selling, otherwise only the cashier's own.
 *
 * @property-read ?Selling $selling
 */
class Receipt extends PosScreen
{
    use PrintsReceipts;

    public int $recordId;

    public function mount(int $record): void
    {
        $this->recordId = $record;
        abort_unless($this->selling, 404);
    }

    #[Computed]
    public function selling(): ?Selling
    {
        return app(PosReceipts::class)->printable($this->recordId);
    }

    public function render()
    {
        return view('livewire.app.pos.receipt')->title($this->selling->code);
    }
}
