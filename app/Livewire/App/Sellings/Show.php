<?php

namespace App\Livewire\App\Sellings;

use App\Features\PrintSellingA5;
use App\Livewire\App\Concerns\SecuresInitialPrice;
use App\Livewire\App\Pos\Concerns\PrintsReceipts;
use App\Livewire\App\Screen;
use App\Models\Tenants\About;
use App\Models\Tenants\Selling;
use Livewire\Attributes\Computed;

/**
 * Filament ViewSelling: the sale, its member, its items (the
 * SellingDetailsRelationManager) and the totals, with the print invoice
 * (PrintSellingA5) and print receipt actions.
 *
 * @property-read Selling $selling
 */
class Show extends Screen
{
    use PrintsReceipts;
    use SecuresInitialPrice;

    protected string|array|null $permission = 'read selling';

    public int $recordId;

    public function mount(int $record): void
    {
        $this->recordId = $record;
        $this->selling;
    }

    #[Computed]
    public function selling(): Selling
    {
        return Selling::query()
            ->with([
                'sellingDetails.product',
                'user' => fn ($query) => $query->withTrashed(),
                'paymentMethod',
                'member',
                'table',
                'receivable',
            ])
            ->findOrFail($this->recordId);
    }

    #[Computed]
    public function about(): ?About
    {
        return About::first();
    }

    public function canPrintReceipt(): bool
    {
        return $this->allows('can print selling');
    }

    public function canPrintInvoice(): bool
    {
        return $this->allows('can print selling', PrintSellingA5::class);
    }

    public function render()
    {
        return view('livewire.app.sellings.show')->title(__('View').' '.$this->selling->code);
    }
}
