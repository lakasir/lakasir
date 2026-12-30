<?php

namespace App\Livewire\App\PaymentMethods;

use App\Features\PaymentMethod as PaymentMethodFeature;
use App\Features\Purchasing as PurchasingFeature;
use App\Livewire\App\Concerns\ConfirmsDeletion;
use App\Livewire\App\Concerns\ListsRelatedSellings;
use App\Livewire\App\Concerns\SecuresInitialPrice;
use App\Livewire\App\Purchasings\PurchasingPresenter;
use App\Livewire\App\Screen;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Selling;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * @property-read PaymentMethod $method
 */
class Show extends Screen
{
    /** @use ConfirmsDeletion<PaymentMethod> */
    use ConfirmsDeletion;

    use ListsRelatedSellings;
    use SecuresInitialPrice;

    protected string|array|null $permission = 'read payment method';

    protected ?string $feature = PaymentMethodFeature::class;

    public int $recordId;

    public int $purchasingLimit = 15;

    public function mount(int $record): void
    {
        $this->recordId = $record;
        $this->method;
    }

    #[Computed]
    public function method(): PaymentMethod
    {
        return PaymentMethod::withTrashed()->findOrFail($this->recordId);
    }

    protected function relatedSellingsQuery(): Builder
    {
        return Selling::query()->where('payment_method_id', $this->recordId);
    }

    public function canSeePurchasings(): bool
    {
        return $this->allows('read purchasing', PurchasingFeature::class);
    }

    #[Computed]
    public function purchasingRows(): Collection
    {
        if (! $this->canSeePurchasings()) {
            return collect();
        }

        return Purchasing::query()
            ->where('payment_method_id', $this->recordId)
            ->with('supplier')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit($this->purchasingLimit + 1)
            ->get();
    }

    /**
     * @return array{count: int, total: float}
     */
    #[Computed]
    public function purchasingSummary(): array
    {
        if (! $this->canSeePurchasings()) {
            return [
                'count' => 0,
                'total' => 0.0,
            ];
        }

        $query = Purchasing::query()->where('payment_method_id', $this->recordId);

        return [
            'count' => (clone $query)->count(),
            'total' => (float) $query->sum('total_initial_price'),
        ];
    }

    public function loadMorePurchasings(): void
    {
        $this->purchasingLimit += 15;
        unset($this->purchasingRows);
    }

    protected function purchasingSubtitle(Purchasing $purchasing): string
    {
        return collect([
            '#'.$purchasing->number,
            PurchasingPresenter::date($purchasing->date),
        ])->filter()->implode(' · ');
    }

    /**
     * @return array<int, string>
     */
    public function flags(): array
    {
        $method = $this->method;

        return array_keys(array_filter([
            __('Cash') => $method->is_cash,
            __('Debit') => $method->is_debit,
            __('Credit') => $method->is_credit,
            __('Wallet') => $method->is_wallet,
            'QRIS' => $method->is_qris,
        ]));
    }

    public function canEdit(): bool
    {
        return ! $this->method->trashed() && $this->allows('update payment method');
    }

    public function canDeleteRecord(): bool
    {
        return ! $this->method->trashed() && $this->method->canBeDeleted() && $this->allows('delete payment method');
    }

    protected function deletableQuery(): Builder
    {
        return PaymentMethod::query();
    }

    /**
     * @param  PaymentMethod  $record
     */
    protected function performDelete(Model $record): void
    {
        if (! $record->canBeDeleted()) {
            throw new DomainException(__('This payment method is used by transactions or is the last one, so it cannot be deleted.'));
        }

        $record->delete();
    }

    protected function afterDelete(Model $record): void
    {
        $this->flashToast(__('Deleted'));
        $this->redirect(route('app.payment-methods.index'), navigate: true);
    }

    public function render()
    {
        return view('livewire.app.payment-methods.show')->title($this->method->name);
    }
}
