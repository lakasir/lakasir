<?php

namespace App\Livewire\App\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * Search + filters + "load more" over an Eloquent query.
 *
 * The component implements query(), and may override searchColumns()
 * (plain or "relation.column") and applyFilters(). The view reads
 * $this->rows and $this->hasMore and puts <x-ui.infinite-scroll> at the end.
 *
 * The search (`?q=`) and the filters (`?f[key]=`) live in the URL, so a refresh,
 * the back button or a shared link keeps them; blank filters are dropped.
 *
 * A filter sheet edits `$filterDraft` (a copy of `$filters`); nothing is queried
 * until ListScreen::applyFilterDraft() commits it.
 *
 * @template TModel of Model
 */
trait WithInfiniteList
{
    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** @var array<string, mixed> */
    #[Url(as: 'f', except: [])]
    public array $filters = [];

    /** @var array<string, mixed> */
    public array $filterDraft = [];

    public int $limit = 0;

    /** @var ?Collection<int, TModel> */
    protected ?Collection $fetchedRows = null;

    /**
     * @return Builder<TModel>
     */
    abstract protected function query(): Builder;

    public function mountWithInfiniteList(): void
    {
        $this->limit = $this->perPage();
        $this->syncFilterDraft();
    }

    public function updatingWithInfiniteList(string $name): void
    {
        if ($name === 'search' || str_starts_with($name, 'filters')) {
            $this->limit = $this->perPage();
            $this->forgetRows();
        }
    }

    public function updatedWithInfiniteList(string $name): void
    {
        if (str_starts_with($name, 'filters')) {
            $this->syncFilterDraft();
        }
    }

    public function dehydrateWithInfiniteList(): void
    {
        $this->filters = static::withoutBlankFilters($this->filters);
    }

    public function loadMore(): void
    {
        $this->limit += $this->perPage();
        $this->forgetRows();
    }

    public function resetList(): void
    {
        $this->search = '';
        $this->filters = [];
        $this->limit = $this->perPage();
        $this->forgetRows();
        $this->syncFilterDraft();
    }

    /**
     * @return Collection<int, TModel>
     */
    #[Computed]
    public function rows(): Collection
    {
        return $this->fetchRows()->take($this->limit);
    }

    #[Computed]
    public function hasMore(): bool
    {
        return $this->fetchRows()->count() > $this->limit;
    }

    public function hasActiveFilters(): bool
    {
        return trim($this->search) !== '' || static::withoutBlankFilters($this->filters) !== [];
    }

    protected function syncFilterDraft(): void
    {
        $this->filterDraft = $this->filters;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    protected static function withoutBlankFilters(array $filters): array
    {
        return array_filter($filters, fn ($value) => $value !== null && $value !== '' && $value !== []);
    }

    protected function perPage(): int
    {
        return property_exists($this, 'perPage') ? (int) $this->perPage : 20;
    }

    /**
     * @return array<int, string>
     */
    protected function searchColumns(): array
    {
        return [];
    }

    /**
     * @param  Builder<TModel>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<TModel>
     */
    protected function applyFilters(Builder $query, array $filters): Builder
    {
        return $query;
    }

    /**
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    protected function applySearch(Builder $query, string $term): Builder
    {
        $columns = $this->searchColumns();

        if ($term === '' || $columns === []) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($columns, $term) {
            foreach ($columns as $column) {
                if (str_contains($column, '.')) {
                    [$relation, $field] = explode('.', $column, 2);
                    $query->orWhereRelation($relation, $field, 'like', "%{$term}%");
                } else {
                    $query->orWhere($query->qualifyColumn($column), 'like', "%{$term}%");
                }
            }
        });
    }

    protected function forgetRows(): void
    {
        $this->fetchedRows = null;
        unset($this->rows, $this->hasMore);
    }

    /**
     * @return Collection<int, TModel>
     */
    private function fetchRows(): Collection
    {
        if ($this->fetchedRows === null) {
            $query = $this->applySearch($this->query(), trim($this->search));
            $this->fetchedRows = $this->applyFilters($query, $this->filters)->limit($this->limit + 1)->get();
        }

        return $this->fetchedRows;
    }
}
