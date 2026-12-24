<?php

namespace App\Livewire\App\Pos;

use App\Livewire\App\Pos\Concerns\PrintsReceipts;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Selling;
use App\Services\MobileApp\Pos\PosReceipts;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * The recorded sale after payment (POS v2 payment success step): change or total,
 * reference, method, time, cashier; print the receipt or start a new sale. With `pane` it is the
 * last step of the app.pos right pane and "New sale" swaps the pane back to the cart.
 */
class Success extends PosScreen
{
    use PrintsReceipts;

    public int $recordId;

    #[Locked]
    public bool $pane = false;

    public function mount(int $record, bool $pane = false): void
    {
        $this->recordId = $record;
        $this->pane = $pane;
        abort_unless($this->selling, 404);
    }

    #[Computed]
    public function selling(): ?Selling
    {
        return app(PosReceipts::class)->printable($this->recordId);
    }

    public function isCash(): bool
    {
        $method = $this->selling->paymentMethod;

        return $method && $method->type === PaymentMethod::TYPE_CASH && ! $method->is_credit;
    }

    public function render()
    {
        return view('livewire.app.pos.success')->title(__('Payment successful!'));
    }
}
