<?php

namespace App\Livewire\App;

use App\Livewire\App\Concerns\ConfirmsDeletion;
use App\Livewire\App\Concerns\WithInfiniteList;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A searchable, filterable, infinitely scrolling list with delete. Implement
 * query(); override searchColumns(), applyFilters(), filterChips(), `$perPage`,
 * `$deletePermission`, `$deletes` (false for a list without delete).
 *
 * Filters live in `$filters`, bound to the URL as `?f[<key>]=`. The filter sheet (<x-ui.filter-sheet>) binds the draft
 * (`filterDraft.<key>`, not live) and applyFilterDraft() commits it; status tabs outside the sheet bind `filters.<key>`. The active
 * ones are shown under the search with <x-ui.filter-chips :chips="$this->filterChips()" />,
 * removed one by one with clearFilter() or all at once with resetFilters().
 *
 * @template TModel of Model
 *
 * @property-read Collection<int, TModel> $rows
 */
abstract class ListScreen extends Screen
{
    /** @use ConfirmsDeletion<TModel> */
    use ConfirmsDeletion;

    /** @use WithInfiniteList<TModel> */
    use WithInfiniteList;

    protected int $perPage = 20;

    protected ?string $deletePermission = null;

    protected bool $deletes = true;

    /**
     * Active filters as chip labels, keyed by filter key; several keys joined with "|" share one chip.
     *
     * @return array<string, string>
     */
    public function filterChips(): array
    {
        return [];
    }

    public function clearFilter(string $key): void
    {
        foreach (explode('|', $key) as $name) {
            unset($this->filters[$name]);
        }

        $this->filtersChanged();
    }

    public function applyFilterDraft(): void
    {
        $this->filters = static::withoutBlankFilters($this->filterDraft);
        $this->filtersChanged();
    }

    public function resetFilters(): void
    {
        $this->filters = [];
        $this->filtersChanged();
    }

    protected function filtersChanged(): void
    {
        $this->limit = $this->perPage();
        $this->forgetRows();
        $this->syncFilterDraft();
    }

    /**
     * A yes / no filter value from a select ('1' / '0'), a toggle (true) or a test (1 / 0); null means "all".
     */
    protected static function yesNo(mixed $value): ?bool
    {
        return match (true) {
            $value === true, $value === 1, $value === '1' => true,
            $value === 0, $value === '0' => false,
            default => null,
        };
    }

    protected function chip(string $label, ?string $value): string
    {
        return $label.': '.($value ?? '—');
    }

    protected function yesNoChip(string $label, mixed $value): ?string
    {
        $yes = static::yesNo($value);

        return $yes === null ? null : $this->chip($label, $yes ? __('Yes') : __('No'));
    }

    protected function dateChip(string $label, mixed $date): ?string
    {
        return filled($date) ? $this->chip($label, Carbon::parse($date)->translatedFormat('d M Y')) : null;
    }

    /**
     * @return array<int, string>
     */
    public function yesNoOptions(): array
    {
        return [
            '1' => __('Yes'),
            '0' => __('No'),
        ];
    }
}
