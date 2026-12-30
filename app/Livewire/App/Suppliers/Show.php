<?php

namespace App\Livewire\App\Suppliers;

use App\Features\Purchasing as PurchasingFeature;
use App\Features\Supplier as SupplierFeature;
use App\Livewire\App\Concerns\ConfirmsDeletion;
use App\Livewire\App\Concerns\SecuresInitialPrice;
use App\Livewire\App\Screen;
use App\Models\Tenants\Supplier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Computed;

/**
 * @property-read Supplier $supplier
 */
class Show extends Screen
{
    use ConfirmsDeletion;
    use SecuresInitialPrice;

    protected string|array|null $permission = 'read supplier';

    protected ?string $feature = SupplierFeature::class;

    public int $recordId;

    public int $historyLimit = 10;

    public function mount(int $record): void
    {
        $this->recordId = $record;
        $this->supplier;
    }

    #[Computed]
    public function supplier(): Supplier
    {
        return Supplier::findOrFail($this->recordId);
    }

    public function canSeePurchasings(): bool
    {
        return $this->allows('read purchasing');
    }

    public function canOpenPurchasing(): bool
    {
        return $this->allows('read purchasing', PurchasingFeature::class) && Route::has('app.purchasings.show');
    }

    #[Computed]
    public function purchasings(): Collection
    {
        if (! $this->canSeePurchasings()) {
            return collect();
        }

        return $this->supplier->purchasings()->latest('date')->latest('id')->limit($this->historyLimit + 1)->get();
    }

    public function loadMoreHistory(): void
    {
        $this->historyLimit += 10;
        unset($this->purchasings);
    }

    protected function deletableQuery(): Builder
    {
        return Supplier::query();
    }

    protected function afterDelete(Model $record): void
    {
        $this->flashToast(__('Deleted'));
        $this->redirect(route('app.suppliers.index'), navigate: true);
    }

    public function render()
    {
        return view('livewire.app.suppliers.show')->title($this->supplier->name);
    }
}
