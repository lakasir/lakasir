<?php

namespace App\Filament\Tenant\Pages\POS\Concerns;

use App\Features\Discount;
use App\Models\Tenants\Category;
use App\Models\Tenants\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;

/**
 * Catalog: category tabs, search, paginated product grid/list, product details
 * sheet, barcode (camera + keyboard wedge). Views: pos/catalog/*.
 *
 * Owner: catalog area. Adds to the cart only through InteractsWithCart::addProduct().
 */
trait BrowsesCatalog
{
    /** Search text: matches name, SKU and active barcodes. */
    public string $catalogSearch = '';

    /** Selected category tab: 'all' or a category id. */
    public string|int $catalogCategory = 'all';

    /** How many products the list shows; loadMoreCatalog() adds a page. */
    public int $catalogLimit = 20;

    public function mountCatalog(): void
    {
        $this->catalogSearch = '';
        $this->catalogCategory = 'all';
        $this->catalogLimit = $this->catalogPageSize();
    }

    public function catalogPageSize(): int
    {
        return 20;
    }

    public function updatedCatalogSearch(): void
    {
        $this->resetCatalogPage();
    }

    public function updatedCatalogCategory(): void
    {
        $this->resetCatalogPage();
    }

    public function selectCatalogCategory(string|int $category): void
    {
        $this->catalogCategory = $category === 'all' ? 'all' : (int) $category;
        $this->resetCatalogPage();
    }

    public function clearCatalogSearch(): void
    {
        $this->catalogSearch = '';
        $this->resetCatalogPage();
    }

    /** Infinite scroll: show one more page when there is one. */
    public function loadMoreCatalog(): void
    {
        if (! $this->catalogHasMore) {
            return;
        }

        $this->catalogLimit += $this->catalogPageSize();
        unset($this->catalogFetched, $this->catalogProducts, $this->catalogHasMore);
    }

    /**
     * Shown products for the current tab and search, one page past the limit
     * (to tell whether there are more). Stock is one aggregate column.
     *
     * @return Collection<int, Product>
     */
    #[Computed]
    public function catalogFetched(): Collection
    {
        return $this->catalogQuery()
            ->withAvailableStock()
            ->with(['category:id,name', 'priceUnits'])
            ->orderBy('name')
            ->orderBy('id')
            ->limit($this->catalogLimit + 1)
            ->get();
    }

    /** @return Collection<int, Product> */
    #[Computed]
    public function catalogProducts(): Collection
    {
        return $this->catalogFetched->take($this->catalogLimit);
    }

    #[Computed]
    public function catalogHasMore(): bool
    {
        return $this->catalogFetched->count() > $this->catalogLimit;
    }

    /** @return Collection<int, Category> */
    #[Computed]
    public function catalogCategories(): Collection
    {
        return Category::query()->orderBy('name')->get(['id', 'name']);
    }

    /**
     * Add from the catalog (tile "+" or the product details sheet), then toast.
     * The discount is ignored unless the Discount feature is on.
     */
    public function catalogAdd(
        int $productId,
        float|int|string $qty = 1,
        ?string $note = null,
        float|int|string|null $discount = null,
        ?int $priceUnitId = null,
    ): bool {
        $qty = (float) $qty;
        if ($qty <= 0) {
            return false;
        }

        $note = $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 255) : null;
        $discount = feature(Discount::class) && $discount !== null && $discount !== ''
            ? $this->money($discount)
            : null;

        if (! $this->addProduct($productId, $qty, $note, $discount, $priceUnitId)) {
            return false;
        }

        $name = Product::query()->whereKey($productId)->value('name');
        $this->toast(__(':name added', ['name' => $name]));

        return true;
    }

    /** A code from the keyboard-wedge scanner or the camera: add 1 of the product. */
    public function scanBarcode(string $code): bool
    {
        $code = trim($code);
        if ($code === '') {
            return false;
        }

        $product = Product::findByBarcodeOrSku($code);
        if (! $product) {
            $this->toast(__('No product with code :code', ['code' => $code]), 'danger');

            return false;
        }

        if (! $this->addProduct($product->id, 1)) {
            return false;
        }

        $this->toast(__(':name added', ['name' => $product->name]));

        return true;
    }

    /** "12.50" → "12.5", "3.00" → "3": stock and qty without trailing zeros. */
    public function catalogQty(float|int|string|null $value): string
    {
        $value = (float) $value;

        return $value == round($value) ? (string) (int) round($value) : rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    private function resetCatalogPage(): void
    {
        $this->catalogLimit = $this->catalogPageSize();
        unset($this->catalogFetched, $this->catalogProducts, $this->catalogHasMore);
    }

    /** @return Builder<Product> */
    private function catalogQuery(): Builder
    {
        $search = trim($this->catalogSearch);

        return Product::query()
            ->where('show', true)
            ->when($this->catalogCategory !== 'all' && $this->catalogCategory !== '', function (Builder $query): void {
                $query->where('category_id', (int) $this->catalogCategory);
            })
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(function (Builder $query) use ($like): void {
                    $query->where('name', 'like', $like)
                        ->orWhere('sku', 'like', $like)
                        ->orWhereHas('barcodes', function (Builder $barcodes) use ($like): void {
                            $barcodes->where('code', 'like', $like)->where('is_active', true);
                        });
                });
            });
    }
}
