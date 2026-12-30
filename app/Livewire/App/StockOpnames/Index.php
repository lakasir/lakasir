<?php

namespace App\Livewire\App\StockOpnames;

use App\Constants\StockOpnameStatus;
use App\Features\StockOpname as StockOpnameFeature;
use App\Livewire\App\ListScreen;
use App\Models\Tenants\StockOpname;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;

/**
 * StockOpnameResource list: the StockOpnameOverview counts, status and date
 * range filters, search by number.
 *
 * @extends ListScreen<StockOpname>
 */
class Index extends ListScreen
{
    protected string|array|null $permission = 'read stock opname';

    protected ?string $feature = StockOpnameFeature::class;

    protected bool $deletes = false;

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function overview(): array
    {
        return [
            StockOpnameStatus::approved => StockOpname::whereStatus(StockOpnameStatus::approved)->count(),
            StockOpnameStatus::reviewing => StockOpname::whereStatus(StockOpnameStatus::reviewing)->count(),
            StockOpnameStatus::pending => StockOpname::whereStatus(StockOpnameStatus::pending)->count(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function statuses(): array
    {
        return [
            StockOpnameStatus::pending => __('Pending'),
            StockOpnameStatus::reviewing => __('Reviewing'),
            StockOpnameStatus::approved => __('Approved'),
        ];
    }

    protected function query(): Builder
    {
        return StockOpname::query()->withCount('stockOpnameItems')->latest()->latest('id');
    }

    protected function searchColumns(): array
    {
        return ['number'];
    }

    protected function applyFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when(filled($filters['status'] ?? null), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['start_date'] ?? null, fn (Builder $query, string $date) => $query->whereDate('date', '>=', $date))
            ->when($filters['end_date'] ?? null, fn (Builder $query, string $date) => $query->whereDate('date', '<=', $date));
    }

    public function filterChips(): array
    {
        return array_filter([
            'start_date' => $this->dateChip(__('From'), $this->filters['start_date'] ?? null),
            'end_date' => $this->dateChip(__('Until'), $this->filters['end_date'] ?? null),
        ]);
    }

    public function resetFilters(): void
    {
        $this->filters = array_filter(['status' => $this->filters['status'] ?? null]);
        $this->filtersChanged();
    }

    public function render()
    {
        return view('livewire.app.stock-opnames.index')->title(__('Stock opname'));
    }
}
