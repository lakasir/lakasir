<?php

namespace App\Livewire\App\Categories;

use App\Livewire\App\Concerns\SelectsRows;
use App\Livewire\App\ListScreen;
use App\Models\Tenants\Category;
use Illuminate\Database\Eloquent\Builder;

/**
 * CategoryResource list: search by id or name, the units sold, edit
 * on tap, delete (single and bulk).
 *
 * @extends ListScreen<Category>
 */
class Index extends ListScreen
{
    use SelectsRows;

    protected string|array|null $permission = 'read category';

    protected function query(): Builder
    {
        return Category::query()
            ->withSum('paidSellingDetails as sold_count', 'qty')
            ->latest()
            ->latest('id');
    }

    protected function applySearch(Builder $query, string $term): Builder
    {
        if ($term === '') {
            return $query;
        }

        return $query->where(fn (Builder $query) => $query
            ->where('categories.name', 'like', "%{$term}%")
            ->when(ctype_digit($term), fn (Builder $query) => $query->orWhere('categories.id', (int) $term)));
    }

    protected function deletableQuery(): Builder
    {
        return Category::query();
    }

    public function render()
    {
        return view('livewire.app.categories.index')->title(__('Categories'));
    }
}
