<?php

namespace App\Livewire\App\StockOpnames;

use App\Constants\StockOpnameStatus;
use App\Features\StockOpname as StockOpnameFeature;
use App\Livewire\App\ListScreen;
use App\Models\Tenants\Profile;
use App\Models\Tenants\StockOpname;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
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

    public function timezone(): string
    {
        return Profile::get()->timezone ?: config('app.timezone');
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
        $start = $filters['start_date'] ?? null;
        $end = $filters['end_date'] ?? null;

        return $query
            ->when(filled($filters['status'] ?? null), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(filled($start) && filled($end), fn (Builder $query) => $query->whereBetween('date', [
                Carbon::parse($start, $this->timezone())->setTimezone('UTC'),
                Carbon::parse($end, $this->timezone())->addDay()->setTimezone('UTC'),
            ]));
    }

    public function render()
    {
        return view('livewire.app.stock-opnames.index')->title(__('Stock opname'));
    }
}
