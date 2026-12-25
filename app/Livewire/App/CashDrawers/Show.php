<?php

namespace App\Livewire\App\CashDrawers;

use App\Livewire\App\Screen;
use App\Models\Tenants\CashDrawer;
use App\Services\Tenants\CashDrawerService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * Filament ViewCashDrawer: the shift summary infolist, then the
 * MovementsRelationManager ("Cash in / out") and the SellingsRelationManager
 * ("Transaction History", paid sales only) as tabs.
 */
class Show extends Screen
{
    protected string|array|null $permission = 'read selling';

    public int $recordId;

    #[Url(except: 'summary')]
    public string $tab = 'summary';

    public string $movementSearch = '';

    public string $sellingSearch = '';

    public int $sellingLimit = 20;

    public function mount(int $record): void
    {
        $this->recordId = $record;
        $this->drawer;
    }

    #[Computed]
    public function drawer(): CashDrawer
    {
        return CashDrawer::query()->with([
            'openedBy:id,name',
            'closedBy:id,name',
        ])->findOrFail($this->recordId);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function summary(): array
    {
        return app(CashDrawerService::class)->summary($this->drawer);
    }

    #[Computed]
    public function movements(): Collection
    {
        $term = trim($this->movementSearch);

        return $this->drawer->movements()
            ->with('createdBy:id,name')
            ->when($term !== '', fn ($query) => $query->where('reason', 'like', "%{$term}%"))
            ->oldest('created_at')
            ->oldest('id')
            ->get();
    }

    #[Computed]
    public function sellings(): Collection
    {
        $term = trim($this->sellingSearch);

        return $this->drawer->sellings()
            ->with([
                'user:id,name',
                'paymentMethod:id,name',
            ])
            ->where('is_paid', true)
            ->when($term !== '', fn ($query) => $query->where('code', 'like', "%{$term}%"))
            ->latest('date')
            ->latest('id')
            ->limit($this->sellingLimit + 1)
            ->get();
    }

    public function updatedSellingSearch(): void
    {
        $this->sellingLimit = 20;
    }

    public function loadMoreSellings(): void
    {
        $this->sellingLimit += 20;
    }

    public function canSeeSellings(): bool
    {
        return $this->allows('read selling');
    }

    public function render()
    {
        return view('livewire.app.cash-drawers.show')->title(__('Cash drawer').' #'.$this->recordId);
    }
}
