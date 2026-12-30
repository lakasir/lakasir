<?php

namespace App\Livewire\App\Vouchers;

use App\Features\Voucher as VoucherFeature;
use App\Livewire\App\Concerns\SelectsRows;
use App\Livewire\App\ListScreen;
use App\Livewire\App\Support\LocalDay;
use App\Models\Tenants\Voucher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;

/**
 * @extends ListScreen<Voucher>
 */
class Index extends ListScreen
{
    use SelectsRows;

    protected string|array|null $permission = 'read voucher';

    protected ?string $feature = VoucherFeature::class;

    protected function query(): Builder
    {
        return Voucher::query()->latest('created_at')->latest('id');
    }

    protected function searchColumns(): array
    {
        return [
            'id',
            'name',
            'code',
        ];
    }

    protected function applyFilters(Builder $query, array $filters): Builder
    {
        $today = LocalDay::today();
        $active = static::yesNo($filters['active'] ?? null);
        $expired = static::yesNo($filters['expired'] ?? null);

        return $query
            ->when(($filters['status'] ?? null) === 'active', fn (Builder $q) => $q->whereDate('expired', '>=', $today))
            ->when(($filters['status'] ?? null) === 'expired', fn (Builder $q) => $q->whereDate('expired', '<', $today))
            ->when($filters['type'] ?? null, fn (Builder $q, string $type) => $q->where('type', $type))
            ->when($active === true, fn (Builder $q) => $q->whereDate('start_date', '<=', $today)->whereDate('expired', '>=', $today))
            ->when($active === false, fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->whereDate('start_date', '>', $today)
                ->orWhereDate('expired', '<', $today)))
            ->when($expired === true, fn (Builder $q) => $q->whereDate('expired', '<', $today))
            ->when($expired === false, fn (Builder $q) => $q->whereDate('expired', '>=', $today))
            ->when($filters['period_from'] ?? null, fn (Builder $q, string $date) => $q->whereDate('start_date', '>=', $date))
            ->when($filters['period_until'] ?? null, fn (Builder $q, string $date) => $q->whereDate('expired', '<=', $date));
    }

    /**
     * The voucher types in use (the Filament filter lists the distinct types).
     *
     * @return array<string, string>
     */
    #[Computed]
    public function types(): array
    {
        $labels = [
            'percentage' => __('Percentage'),
            'flat' => __('Flat'),
        ];

        return Voucher::query()->distinct()->orderBy('type')->pluck('type')
            ->mapWithKeys(fn (string $type) => [$type => $labels[$type] ?? $type])
            ->all();
    }

    public function filterChips(): array
    {
        $filters = $this->filters;

        return array_filter([
            'type' => filled($filters['type'] ?? null) ? $this->chip(__('Type'), $this->types[$filters['type']] ?? $filters['type']) : null,
            'active' => $this->yesNoChip(__('Active'), $filters['active'] ?? null),
            'expired' => $this->yesNoChip(__('Expired'), $filters['expired'] ?? null),
            'period_from' => $this->dateChip(__('From'), $filters['period_from'] ?? null),
            'period_until' => $this->dateChip(__('Until'), $filters['period_until'] ?? null),
        ]);
    }

    public function resetFilters(): void
    {
        $this->filters = array_filter(['status' => $this->filters['status'] ?? null]);
        $this->filtersChanged();
    }

    public function isExpired(Voucher $voucher): bool
    {
        return $voucher->isExpiredOn(LocalDay::today());
    }

    public function period(Voucher $voucher): string
    {
        return $voucher->code.' · '.Carbon::parse($voucher->start_date)->translatedFormat('d M Y').' – '.Carbon::parse($voucher->expired)->translatedFormat('d M Y');
    }

    public function nominal(Voucher $voucher): string
    {
        if ($voucher->type === 'percentage') {
            return rtrim(rtrim(number_format((float) $voucher->nominal, 2, '.', ''), '0'), '.').'%';
        }

        return price_format((float) $voucher->nominal);
    }

    public function render()
    {
        return view('livewire.app.vouchers.index')->title(__('Vouchers'));
    }
}
