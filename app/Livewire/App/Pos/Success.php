<?php

namespace App\Livewire\App\Pos;

use App\Livewire\App\Pos\Concerns\PrintsReceipts;
use App\Models\Tenants\Selling;
use App\Services\MobileApp\Pos\PosCheckout;
use App\Services\MobileApp\Pos\PosReceipts;
use Livewire\Attributes\Locked;

/**
 * The recorded sale after payment (app.pos.success/{record}). record is the sale's client reference
 * (a local-first sale, also one still waiting in the outbox) or a sale id. The browser renders it
 * from its outbox; a stored sale the device does not hold comes from the server (summary).
 */
class Success extends PosScreen
{
    use PrintsReceipts;

    /**
     * Record of the one success page the service worker keeps for offline use (any sale renders in it).
     */
    public const SHELL = 'local';

    #[Locked]
    public string $record;

    #[Locked]
    public ?array $sale = null;

    public function mount(string $record): void
    {
        abort_unless(preg_match('/^[A-Za-z0-9-]{1,64}$/', $record) === 1, 404);

        $this->record = $record;
        $selling = ctype_digit($record)
            ? app(PosReceipts::class)->printable((int) $record)
            : $this->byReference($record);

        abort_if(ctype_digit($record) && ! $selling, 404);

        $this->sale = $selling ? app(PosCheckout::class)->summary($selling) : null;
    }

    public function render()
    {
        return view('livewire.app.pos.success')->title(__('Payment successful!'));
    }

    private function byReference(string $reference): ?Selling
    {
        $selling = app(PosCheckout::class)->existing($reference);

        return $selling ? app(PosReceipts::class)->printable($selling->id) : null;
    }
}
