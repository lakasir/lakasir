<?php

namespace App\Livewire\App\Pos;

use App\Features\Discount;
use App\Features\ProductBarcode;
use App\Features\ProductStock;
use App\Livewire\App\Shift\Concerns\RemindsShift;
use App\Models\Tenants\Category;
use App\Models\Tenants\Product;
use App\Services\MobileApp\Pos\PosCart;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;

/**
 * POS catalog (POS v2 BrowsesCatalog): search by name / SKU / barcode, category chips,
 * products with stock and price units, product sheet (qty, unit, note, discount),
 * barcode by keyboard wedge, search box or camera. The cart bar opens app.pos.cart; from 840px
 * the cart, payment and success live in the right pane (Pos\Pane) instead.
 */
class Catalog extends PosScreen
{
    use RemindsShift;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $category = '';

    public int $limit = 20;

    /**
     * @var array{product_id: ?int, qty: int|float|string, note: ?string, discount: float|int|string|null, price_unit_id: int|string|null}
     */
    public array $detail = [
        'product_id' => null,
        'qty' => 1,
        'note' => null,
        'discount' => null,
        'price_unit_id' => '',
    ];

    public function mount(): void
    {
        $this->redirectWhenShiftClosed();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCategory(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->category = '';
        $this->resetPage();
    }

    public function loadMore(): void
    {
        if ($this->hasMore) {
            $this->limit += 20;
            unset($this->fetched, $this->products, $this->hasMore);
        }
    }

    /**
     * @return Collection<int, Product>
     */
    #[Computed]
    public function fetched(): Collection
    {
        $search = trim($this->search);

        return Product::query()
            ->where('show', true)
            ->when($this->category !== '', fn (Builder $query) => $query->where('category_id', (int) $this->category))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(function (Builder $query) use ($like): void {
                    $query->where('name', 'like', $like)
                        ->orWhere('sku', 'like', $like)
                        ->orWhereHas('barcodes', fn (Builder $barcodes) => $barcodes->where('code', 'like', $like)->where('is_active', true));
                });
            })
            ->withAvailableStock()
            ->with(['category:id,name', 'priceUnits'])
            ->orderBy('name')
            ->orderBy('id')
            ->limit($this->limit + 1)
            ->get();
    }

    /**
     * @return Collection<int, Product>
     */
    #[Computed]
    public function products(): Collection
    {
        return $this->fetched->take($this->limit);
    }

    #[Computed]
    public function hasMore(): bool
    {
        return $this->fetched->count() > $this->limit;
    }

    /**
     * @return Collection<int, Category>
     */
    #[Computed]
    public function categories(): Collection
    {
        return Category::query()->orderBy('name')->get(['id', 'name']);
    }

    /**
     * Qty in the cart per product id.
     *
     * @return SupportCollection<int, float>
     */
    #[Computed]
    public function inCart(): SupportCollection
    {
        return $this->cart->lines()->groupBy('product_id')->map(fn ($lines) => (float) $lines->sum('qty'));
    }

    #[Computed]
    public function detailProduct(): ?Product
    {
        return $this->detail['product_id']
            ? Product::query()->withAvailableStock()->with(['category:id,name', 'priceUnits'])->find($this->detail['product_id'])
            : null;
    }

    public function showStock(): bool
    {
        return (bool) feature(ProductStock::class);
    }

    public function canScan(): bool
    {
        return (bool) feature(ProductBarcode::class);
    }

    public function discountEnabled(): bool
    {
        return (bool) feature(Discount::class);
    }

    public function add(int $productId): bool
    {
        $added = $this->attempt(fn (PosCart $cart) => $cart->add($productId));

        if ($added) {
            $this->addedToast($productId);
        }

        return $added;
    }

    #[On('app-pos-pane-changed')]
    public function paneChanged(): void
    {
        unset($this->inCart);
    }

    public function showProduct(int $productId): void
    {
        $line = $this->cart->lines()->firstWhere('product_id', $productId);

        $this->detail = [
            'product_id' => $productId,
            'qty' => 1,
            'note' => $line?->note,
            'discount' => null,
            'price_unit_id' => '',
        ];
        unset($this->detailProduct);

        if (! $this->detailProduct) {
            $this->toastError(__('Product not found'));

            return;
        }

        $this->openSheet('product');
    }

    public function addDetail(): bool
    {
        $productId = (int) $this->detail['product_id'];
        $unit = $this->detail['price_unit_id'];

        $added = $this->attempt(fn (PosCart $cart) => $cart->add(
            $productId,
            (float) $cart->money($this->detail['qty']),
            $this->detail['note'],
            $this->discountEnabled() ? $this->detail['discount'] : null,
            $unit === '' || $unit === null ? null : (int) $unit,
        ));

        if ($added) {
            $this->closeSheet();
            $this->addedToast($productId);
        }

        return $added;
    }

    /**
     * A code from the camera or a keyboard-wedge scanner: add 1 of the product.
     */
    public function scanBarcode(string $code): bool
    {
        $product = null;
        $added = $this->attempt(function (PosCart $cart) use ($code, &$product): void {
            $product = $cart->scan($code);
        });

        if ($added) {
            $this->toast(__(':name added', ['name' => $product->name]));
            $this->dispatch('app-pos-cart-changed');
        }

        return $added;
    }

    /**
     * Enter in the search box: a code that is exactly a barcode or SKU adds the product.
     */
    public function submitSearch(): void
    {
        $code = trim($this->search);

        if ($code === '' || ! $this->canScan() || ! Product::findByBarcodeOrSku($code)) {
            return;
        }

        if ($this->scanBarcode($code)) {
            $this->search = '';
            $this->resetPage();
        }
    }

    public function qty(float|int|string|null $value): string
    {
        $value = (float) $value;

        return $value == round($value) ? (string) (int) round($value) : rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    public function render()
    {
        return view('livewire.app.pos.catalog')->title(__('Cashier'));
    }

    private function resetPage(): void
    {
        $this->limit = 20;
        unset($this->fetched, $this->products, $this->hasMore);
    }

    private function addedToast(int $productId): void
    {
        unset($this->inCart);
        $this->toast(__(':name added', ['name' => Product::query()->whereKey($productId)->value('name')]));
        $this->dispatch('app-pos-cart-changed');
    }
}
