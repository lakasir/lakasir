<?php

namespace App\Livewire\App\CashDrawers;

use App\Livewire\App\ListScreen;
use App\Livewire\App\Support\LocalDay;
use App\Models\Company;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\User;
use App\Services\Tenants\CashDrawerService;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;

/**
 * Filament CashDrawerResource list: every shift, newest first, with its
 * expected cash and difference from CashDrawerService::summary(), filtered by
 * who opened it, still open (yes / no) and the opening date window. Read only.
 *
 * @extends ListScreen<CashDrawer>
 */
class Index extends ListScreen
{
    protected string|array|null $permission = 'read selling';

    protected bool $deletes = false;

    protected function query(): Builder
    {
        return CashDrawer::query()
            ->with([
                'openedBy:id,name',
                'closedBy:id,name',
            ])
            ->latest('created_at')
            ->latest('id');
    }

    protected function applyFilters(Builder $query, array $filters): Builder
    {
        $open = static::yesNo($filters['open'] ?? null);

        return $query
            ->when($filters['opened_by'] ?? null, fn (Builder $q, $userId) => $q->where('opened_by', $userId))
            ->when($open === true, fn (Builder $q) => $q->whereNull('closed_by'))
            ->when($open === false, fn (Builder $q) => $q->whereNotNull('closed_by'))
            ->when($filters['from'] ?? null, fn (Builder $q, string $date) => $q->where('created_at', '>=', LocalDay::start($date)))
            ->when($filters['until'] ?? null, fn (Builder $q, string $date) => $q->where('created_at', '<', LocalDay::end($date)));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    #[Computed]
    public function summaries(): array
    {
        $service = app(CashDrawerService::class);

        return $this->rows->mapWithKeys(fn (CashDrawer $drawer) => [$drawer->id => $service->summary($drawer)])->all();
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function users(): array
    {
        return User::query()
            ->whereHas('companies', fn (Builder $query) => $query->whereKey(Company::currentId()))
            ->orWhereIn('id', CashDrawer::query()->select('opened_by'))
            ->get([
                'id',
                'name',
                'email',
            ])
            ->mapWithKeys(fn (User $user) => [$user->id => $user->cashier_name])
            ->all();
    }

    public function filterChips(): array
    {
        $filters = $this->filters;

        return array_filter([
            'opened_by' => filled($filters['opened_by'] ?? null) ? $this->chip(__('Opened by'), $this->users[$filters['opened_by']] ?? null) : null,
            'open' => $this->yesNoChip(__('Still open'), $filters['open'] ?? null),
            'from' => $this->dateChip(__('From'), $filters['from'] ?? null),
            'until' => $this->dateChip(__('Until'), $filters['until'] ?? null),
        ]);
    }

    protected function filtersChanged(): void
    {
        parent::filtersChanged();
        unset($this->summaries);
    }

    public function loadMore(): void
    {
        parent::loadMore();
        unset($this->summaries);
    }

    public function render()
    {
        return view('livewire.app.cash-drawers.index')->title(__('Cash Drawer History'));
    }
}
