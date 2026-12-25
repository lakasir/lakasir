<?php

namespace App\Livewire\App\Purchasings;

use App\Constants\PurchasingStatus;
use App\Features\Purchasing as PurchasingFeature;
use App\Livewire\App\Concerns\SecuresInitialPrice;
use App\Livewire\App\ListScreen;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Profile;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Supplier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;

class Index extends ListScreen
{
    use SecuresInitialPrice;

    protected string|array|null $permission = 'read purchasing';

    protected ?string $feature = PurchasingFeature::class;

    protected function query(): Builder
    {
        return Purchasing::query()
            ->with([
                'supplier',
                'paymentMethod',
            ])
            ->withCount('stocks')
            ->latest('created_at')
            ->latest('id');
    }

    protected function searchColumns(): array
    {
        return [
            'number',
            'supplier.name',
            'paymentMethod.name',
        ];
    }

    protected function applyFilters(Builder $query, array $filters): Builder
    {
        $paid = static::yesNo($filters['payment_status'] ?? null);

        $query
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($paid !== null, fn (Builder $q) => $q->where('payment_status', $paid))
            ->when($filters['supplier_id'] ?? null, fn (Builder $q, $supplierId) => $q->where('supplier_id', $supplierId))
            ->when($filters['payment_method_id'] ?? null, fn (Builder $q, $methodId) => $q->where('payment_method_id', $methodId));

        $start = $filters['start_date'] ?? null;
        $end = $filters['end_date'] ?? null;

        if (! $start || ! $end) {
            return $query;
        }

        $timezone = Profile::get()->timezone ?: config('app.timezone');

        return $query->whereBetween('date', [
            Carbon::parse($start, $timezone)->startOfDay()->setTimezone('UTC'),
            Carbon::parse($end, $timezone)->startOfDay()->addDay()->setTimezone('UTC'),
        ]);
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function stats(): array
    {
        $counts = Purchasing::query()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');

        return [
            PurchasingStatus::approved => (int) ($counts[PurchasingStatus::approved] ?? 0),
            PurchasingStatus::reviewing => (int) ($counts[PurchasingStatus::reviewing] ?? 0),
            PurchasingStatus::pending => (int) ($counts[PurchasingStatus::pending] ?? 0),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function paymentStatuses(): array
    {
        return [
            '0' => __('Unpaid'),
            '1' => __('Paid'),
        ];
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function suppliers(): array
    {
        return Supplier::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function paymentMethods(): array
    {
        return PaymentMethod::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    public function filterChips(): array
    {
        $filters = $this->filters;
        $paid = static::yesNo($filters['payment_status'] ?? null);

        return array_filter([
            'start_date|end_date' => $this->hasDateFilter()
                ? PurchasingPresenter::date($filters['start_date']).' – '.PurchasingPresenter::date($filters['end_date'])
                : null,
            'payment_status' => $paid === null ? null : $this->chip(__('Payment status'), $this->paymentStatuses()[$paid ? '1' : '0']),
            'supplier_id' => filled($filters['supplier_id'] ?? null) ? $this->chip(__('Supplier'), $this->suppliers[$filters['supplier_id']] ?? null) : null,
            'payment_method_id' => filled($filters['payment_method_id'] ?? null) ? $this->chip(__('Payment method'), $this->paymentMethods[$filters['payment_method_id']] ?? null) : null,
        ]);
    }

    public function resetFilters(): void
    {
        $this->filters = array_filter(['status' => $this->filters['status'] ?? null]);
        $this->filtersChanged();
    }

    public function hasDateFilter(): bool
    {
        return ! empty($this->filters['start_date']) && ! empty($this->filters['end_date']);
    }

    public function clearDateFilter(): void
    {
        unset($this->filters['start_date'], $this->filters['end_date']);
        $this->forgetRows();
    }

    public function render()
    {
        return view('livewire.app.purchasings.index')->title(__('Purchasing'));
    }
}
