<?php

namespace App\Livewire\App\Products;

use App\Features\ProductStock;
use App\Livewire\App\Concerns\SelectsRows;
use App\Livewire\App\ListScreen;
use App\Models\Tenants\Category;
use App\Models\Tenants\Product;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;

/**
 * @extends ListScreen<Product>
 */
class Index extends ListScreen
{
    use SelectsRows;

    protected string|array|null $permission = 'read product';

    public function handleScan(?string $code): void
    {
        $code = trim((string) $code);

        if ($code === '') {
            return;
        }

        $product = Product::findByBarcodeOrSku($code);

        if ($product) {
            $this->redirect(route('app.products.show', ['record' => $product->getKey()]), navigate: true);

            return;
        }

        $this->search = $code;
        $this->limit = $this->perPage();
        $this->forgetRows();
    }

    public function tracksStock(): bool
    {
        return (bool) feature(ProductStock::class);
    }

    protected function query(): Builder
    {
        return Product::query()
            ->with('category')
            ->withSum('stocks', 'stock')
            ->latest()
            ->latest('id');
    }

    protected function applySearch(Builder $query, string $term): Builder
    {
        if ($term === '') {
            return $query;
        }

        return $query->where(fn (Builder $query) => $query
            ->matchingSearch($term)
            ->orWhereRelation('category', 'name', 'like', "%{$term}%")
            ->when(ctype_digit($term), fn (Builder $query) => $query->orWhere('products.id', (int) $term)));
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function categories(): array
    {
        return $this->tracksStock() ? Category::query()->orderBy('name')->pluck('name', 'id')->all() : [];
    }

    public function filterChips(): array
    {
        $filters = $this->filters;
        $trashed = [
            'with' => __('With trashed'),
            'only' => __('Only trashed'),
        ];

        return array_filter([
            'category_id' => filled($filters['category_id'] ?? null) ? $this->chip(__('Category'), $this->categories[$filters['category_id']] ?? '—') : null,
            'is_non_stock' => $this->tracksStock() ? $this->yesNoChip(__('Non stock'), $filters['is_non_stock'] ?? null) : null,
            'expired' => $this->yesNoChip(__('Expired'), $filters['expired'] ?? null),
            'trashed' => $trashed[$filters['trashed'] ?? ''] ?? null,
        ]);
    }

    protected function applyFilters(Builder $query, array $filters): Builder
    {
        $status = $filters['show'] ?? '';
        $expired = static::yesNo($filters['expired'] ?? null);
        $nonStock = $this->tracksStock() ? static::yesNo($filters['is_non_stock'] ?? null) : null;
        $category = $this->tracksStock() ? ($filters['category_id'] ?? null) : null;

        return $query
            ->when($expired === true, fn (Builder $query) => $query->nearestExpiredProduct())
            ->when($expired === false, fn (Builder $query) => $query->whereDoesntHave('stocks', fn (Builder $stocks) => $stocks
                ->whereNotNull('expired')
                ->whereDate('expired', '<=', now()->addDays(20))))
            ->when(filled($category), fn (Builder $query) => $query->where('category_id', $category))
            ->when($nonStock !== null, fn (Builder $query) => $query->where('is_non_stock', $nonStock))
            ->when($status !== '' && $status !== null, fn (Builder $query) => $query->where('show', (bool) $status))
            ->when(($filters['trashed'] ?? '') === 'with', fn (Builder $query) => $query->withTrashed())
            ->when(($filters['trashed'] ?? '') === 'only', fn (Builder $query) => $query->onlyTrashed());
    }

    protected function deletableQuery(): Builder
    {
        return Product::query();
    }

    public function render()
    {
        return view('livewire.app.products.index')->title(__('Products'));
    }
}
