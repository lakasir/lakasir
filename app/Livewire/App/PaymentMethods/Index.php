<?php

namespace App\Livewire\App\PaymentMethods;

use App\Features\PaymentMethod as PaymentMethodFeature;
use App\Livewire\App\Concerns\SelectsRows;
use App\Livewire\App\ListScreen;
use App\Models\Tenants\PaymentMethod;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;

/**
 * @extends ListScreen<PaymentMethod>
 *
 * @property-read bool $moreThanOneMethod
 */
class Index extends ListScreen
{
    use SelectsRows;

    protected string|array|null $permission = 'read payment method';

    protected ?string $feature = PaymentMethodFeature::class;

    protected function query(): Builder
    {
        return PaymentMethod::query()
            ->withCount([
                'paidSellings as paid_sellings_count',
                'paidPurchasings as paid_purchasings_count',
                'receivablePayments as receivable_payments_count',
            ])
            ->orderBy('id');
    }

    protected function searchColumns(): array
    {
        return ['name'];
    }

    protected function applyFilters(Builder $query, array $filters): Builder
    {
        $query = match ($filters['trashed'] ?? null) {
            'with' => $query->withTrashed(),
            'only' => $query->onlyTrashed(),
            default => $query,
        };

        foreach (array_keys($this->flagFilters()) as $flag) {
            $value = static::yesNo($filters[$flag] ?? null);
            $query->when($value !== null, fn (Builder $q) => $q->where($flag, $value));
        }

        return $query;
    }

    /**
     * The Filament ternary filters: flag column => label.
     *
     * @return array<string, string>
     */
    public function flagFilters(): array
    {
        return [
            'is_cash' => __('Cash'),
            'is_debit' => __('Debit'),
            'is_credit' => __('Credit'),
            'is_wallet' => __('Wallet'),
            'is_qris' => 'QRIS',
        ];
    }

    public function filterChips(): array
    {
        $chips = [];

        foreach ($this->flagFilters() as $flag => $label) {
            $chips[$flag] = $this->yesNoChip($label, $this->filters[$flag] ?? null);
        }

        return array_filter($chips);
    }

    public function resetFilters(): void
    {
        $this->filters = array_filter(['trashed' => $this->filters['trashed'] ?? null]);
        $this->filtersChanged();
    }

    protected function deletableQuery(): Builder
    {
        return PaymentMethod::query()->withCount([
            'paidSellings as paid_sellings_count',
            'paidPurchasings as paid_purchasings_count',
            'receivablePayments as receivable_payments_count',
        ]);
    }

    #[Computed]
    public function moreThanOneMethod(): bool
    {
        return PaymentMethod::count() > 1;
    }

    public function canDeleteRow(PaymentMethod $method): bool
    {
        return ! $method->trashed() && $method->canBeDeleted($this->moreThanOneMethod) && Gate::allows('delete', $method);
    }

    public function canSelectRows(): bool
    {
        return ($this->filters['trashed'] ?? '') !== 'only'
            && $this->moreThanOneMethod
            && PaymentMethod::query()
                ->whereDoesntHave('paidSellings')
                ->whereDoesntHave('paidPurchasings')
                ->whereDoesntHave('receivablePayments')
                ->exists();
    }

    protected function afterDeleteSelected(int $deleted): void
    {
        unset($this->moreThanOneMethod);
    }

    public function canRestoreRow(PaymentMethod $method): bool
    {
        return $method->trashed() && Gate::allows('restore', $method);
    }

    protected function performDelete(Model $record): void
    {
        if (! $record->canBeDeleted()) {
            throw new DomainException(__('This payment method is used by transactions or is the last one, so it cannot be deleted.'));
        }

        $record->delete();
    }

    protected function afterDelete(Model $record): void
    {
        unset($this->moreThanOneMethod);
        $this->forgetRows();
    }

    public function restore(int $id): void
    {
        $method = PaymentMethod::onlyTrashed()->findOrFail($id);

        abort_unless(Gate::allows('restore', $method), 403);

        $method->restore();
        unset($this->moreThanOneMethod);
        $this->forgetRows();
        $this->toast(__('Restored'));
    }

    /**
     * @return array<int, string>
     */
    public function flags(PaymentMethod $method): array
    {
        return array_keys(array_filter([
            __('Cash') => $method->is_cash,
            __('Debit') => $method->is_debit,
            __('Credit') => $method->is_credit,
            __('Wallet') => $method->is_wallet,
            'QRIS' => $method->is_qris,
        ]));
    }

    public function render()
    {
        return view('livewire.app.payment-methods.index')->title(__('Payment methods'));
    }
}
