<?php

namespace App\Livewire\App\Products;

use App\Constants\StockType;
use App\Events\RecalculateEvent;
use App\Features\PrintProductLabel;
use App\Features\ProductBarcode;
use App\Features\ProductExpired;
use App\Features\ProductInitialPrice;
use App\Features\ProductStock;
use App\Livewire\App\Concerns\ConfirmsDeletion;
use App\Livewire\App\Concerns\SecuresInitialPrice;
use App\Livewire\App\Screen;
use App\Models\Tenants\PriceUnit;
use App\Models\Tenants\Product;
use App\Models\Tenants\SellingDetail;
use App\Models\Tenants\Setting;
use App\Models\Tenants\Stock;
use App\Rules\UniqueBarcode;
use App\Services\MobileApp\ProductStockHistory;
use App\Services\Tenants\StockService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * ViewProduct: the infolist, the StatsProduct widget, the header actions
 * (add barcode, print label, activate, non-stock, delete, restore, force
 * delete) and the relation managers as tabs: stock history, barcodes,
 * selling details and price units.
 *
 * @property-read Product $product
 */
class Show extends Screen
{
    use ConfirmsDeletion;
    use SecuresInitialPrice;

    protected string|array|null $permission = 'read product';

    public int $recordId;

    #[Url]
    public string $tab = '';

    public int $tabLimit = 20;

    public string $stockKind = '';

    public bool $selecting = false;

    /** @var array<int, int> */
    public array $selected = [];

    /** @var array<string, mixed> */
    public array $barcodeForm = [];

    /** @var array<string, mixed> */
    public array $stockForm = [];

    /** @var array<string, mixed> */
    public array $priceUnitForm = [];

    public function mount(int $record): void
    {
        $this->recordId = $record;
        $this->product;

        if (! array_key_exists($this->tab, $this->tabs())) {
            $this->tab = (string) array_key_first($this->tabs());
        }
    }

    #[Computed]
    public function product(): Product
    {
        return Product::withTrashed()->with([
            'category',
            'primaryBarcode',
        ])->findOrFail($this->recordId);
    }

    public function enabled(string $feature): bool
    {
        return (bool) feature($feature);
    }

    public function canUpdate(): bool
    {
        return ! $this->product->trashed() && Gate::allows('update', $this->product);
    }

    public function canPrintLabel(): bool
    {
        return $this->allows('can print label', PrintProductLabel::class);
    }

    /**
     * @return array<string, string>
     */
    public function tabs(): array
    {
        $tabs = [];

        if (! $this->product->is_non_stock && $this->enabled(ProductStock::class)) {
            $tabs['stocks'] = __('Stock History');
        }

        if ($this->enabled(ProductBarcode::class)) {
            $tabs['barcodes'] = __('Barcodes');
        }

        $tabs['selling-details'] = __('Selling Details');
        $tabs['price-units'] = __('Price Units');

        return $tabs;
    }

    public function updatedTab(): void
    {
        $this->tabLimit = 20;
        $this->selecting = false;
        $this->selected = [];
    }

    public function updatedStockKind(): void
    {
        if (! in_array($this->stockKind, ProductStockHistory::kinds(), true)) {
            $this->stockKind = '';
        }

        $this->tabLimit = 20;
        $this->selecting = false;
        $this->selected = [];
    }

    /**
     * @return array<string, string>
     */
    public function stockKinds(): array
    {
        return [
            '' => __('All'),
            ProductStockHistory::MANUAL => __('Stock in'),
            ProductStockHistory::PURCHASE => __('Purchase'),
            ProductStockHistory::OPNAME => __('Stock Opname'),
        ];
    }

    /**
     * Bulk delete inside the stock history and price unit tabs, like the
     * relation managers' DeleteBulkAction, with the same permissions as the
     * single delete on each row.
     */
    public function canSelectTabRows(): bool
    {
        if ($this->product->trashed()) {
            return false;
        }

        return match ($this->tab) {
            'stocks' => $this->allows('delete product stock'),
            'price-units' => $this->canUpdate(),
            default => false,
        };
    }

    public function toggleSelecting(): void
    {
        $this->selecting = ! $this->selecting && $this->canSelectTabRows();
        $this->selected = [];
    }

    public function toggleSelected(int $id): void
    {
        $this->selected = in_array($id, $this->selected, true)
            ? array_values(array_diff($this->selected, [$id]))
            : [
                ...$this->selected,
                $id,
            ];
    }

    public function isSelected(int $id): bool
    {
        return in_array($id, $this->selected, true);
    }

    public function confirmDeleteSelected(): void
    {
        if ($this->selected === []) {
            return;
        }

        $this->confirmAction('deleteSelected', [], __('Delete :count selected?', ['count' => count($this->selected)]));
    }

    public function deleteSelected(): void
    {
        abort_unless($this->canSelectTabRows(), 403);

        if ($this->tab === 'stocks') {
            $this->authorizeTo('delete product stock', ProductStock::class);
        }

        $product = $this->product;
        $ids = $this->selected;

        $deleted = match ($this->tab) {
            'stocks' => $product->stocks()->whereNull('purchasing_id')->whereKey($ids)->get()->each->delete()->count(),
            'price-units' => $product->priceUnits()->whereKey($ids)->get()->each->delete()->count(),
        };

        if ($this->tab === 'stocks' && $deleted > 0) {
            RecalculateEvent::dispatch(collect([$product]), []);
        }

        $this->selecting = false;
        $this->selected = [];
        unset($this->stockHistory, $this->priceUnits, $this->stats, $this->product);
        $this->toast(__(':count deleted', ['count' => $deleted]));
    }

    public function loadMoreTab(): void
    {
        $this->tabLimit += 20;
    }

    /**
     * Stock (with the low-stock note), sold, profit (sales after line discounts minus cost), discount.
     *
     * @return array<string, mixed>
     */
    #[Computed]
    public function stats(): array
    {
        $product = $this->product;
        $sold = SellingDetail::query()
            ->addSelect(
                DB::raw('sum(cost) as cost'),
                DB::raw('sum(qty) as sold'),
                DB::raw('sum(price - discount_price) as price'),
                DB::raw('sum(discount_price) as discount_price')
            )
            ->whereProductId($product->id)
            ->groupBy('product_id')
            ->first();

        $stock = null;
        $stockNote = null;

        if (! $product->is_non_stock) {
            $stock = (float) $product->stocks()->sum('stock');

            if ($product->stock <= Setting::get('minimum_stock_nofication', 0)) {
                $stockNote = $product->stock > 0
                    ? __('notifications.stocks.single-runs-out', ['product' => $product->name])
                    : __('notifications.stocks.single-out-of-stock', ['product' => $product->name]);
            }
        }

        return [
            'stock' => $stock,
            'stock_note' => $stockNote,
            'sold' => (float) ($sold->sold ?? 0),
            'revenue' => (float) ($sold->price ?? 0) - (float) ($sold->cost ?? 0),
            'discount' => (float) ($sold->discount_price ?? 0),
        ];
    }

    /**
     * The stock timeline: manual entries, purchases (pending ones flagged) and approved stock opname
     * adjustments; only manual entries can be edited or deleted here.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function stockHistory(): Collection
    {
        return (new ProductStockHistory)->entries($this->product, $this->stockKind ?: null, $this->tabLimit + 1);
    }

    #[Computed]
    public function barcodes(): Collection
    {
        return $this->product->barcodes()->orderBy('id')->limit($this->tabLimit + 1)->get();
    }

    #[Computed]
    public function sellingDetails(): Collection
    {
        return $this->product->sellingDetails()->with('selling')->latest()->latest('id')->limit($this->tabLimit + 1)->get();
    }

    #[Computed]
    public function priceUnits(): Collection
    {
        return $this->product->priceUnits()->orderBy('id')->limit($this->tabLimit + 1)->get();
    }

    public function toggleShow(): void
    {
        abort_unless($this->canUpdate(), 403);

        $product = $this->product;
        $product->show = ! $product->show;
        $product->save();

        unset($this->product);
        $this->toast($product->show ? __('Status active') : __('Status inactive'));
    }

    public function toggleNonStock(): void
    {
        abort_unless($this->canUpdate() && $this->enabled(ProductStock::class), 403);

        $product = $this->product;
        $product->is_non_stock = ! $product->is_non_stock;

        if ($product->is_non_stock) {
            $product->stock = 0;
        }

        $product->save();

        unset($this->product, $this->stats);

        if (! array_key_exists($this->tab, $this->tabs())) {
            $this->tab = (string) array_key_first($this->tabs());
        }

        $this->toast($product->is_non_stock ? __('Marked as non stock') : __('Marked as stock'));
    }

    public function openBarcodeSheet(): void
    {
        $this->authorizeBarcode();
        $this->resetValidation();
        $this->barcodeForm = [
            'code' => '',
            'type' => 'primary',
            'description' => '',
            'is_active' => true,
        ];
        $this->openSheet('product-barcode');
    }

    public function saveBarcode(): void
    {
        $this->authorizeBarcode();

        $data = $this->validate([
            'barcodeForm.code' => ['required', 'string', 'max:255', new UniqueBarcode],
            'barcodeForm.type' => ['required', Rule::in(Form::BARCODE_TYPES)],
            'barcodeForm.description' => ['nullable', 'string', 'max:255'],
            'barcodeForm.is_active' => ['boolean'],
        ], [], [
            'barcodeForm.code' => __('Barcode'),
            'barcodeForm.type' => __('Type'),
            'barcodeForm.description' => __('Description'),
        ])['barcodeForm'];

        $this->product->barcodes()->create([
            'code' => $data['code'],
            'type' => $data['type'],
            'description' => $data['description'] ?: null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        unset($this->barcodes, $this->product);
        $this->closeSheet();
        $this->toast(__('Barcode added'));
    }

    public function openStockSheet(?int $stockId = null): void
    {
        $this->authorizeTo($stockId ? 'update product stock' : 'create product stock', ProductStock::class);

        if ($this->initialPriceLocked()) {
            $this->openSheet('unlock-initial-price');

            return;
        }

        $stock = $stockId ? $this->product->stocks()->whereNull('purchasing_id')->findOrFail($stockId) : null;

        $this->resetValidation();
        $this->stockForm = [
            'id' => $stock?->id,
            'type' => $stock->type ?? StockType::in,
            'stock' => $stock ? (float) $stock->stock : null,
            'expired' => $stock?->expired ? substr((string) $stock->expired, 0, 10) : null,
            'initial_price' => $stock ? (float) $stock->initial_price : (float) $this->product->initial_price,
            'selling_price' => $stock ? (float) $stock->selling_price : (float) $this->product->selling_price,
        ];
        $this->openSheet('product-stock');
    }

    public function saveStock(StockService $stockService): void
    {
        $editing = filled($this->stockForm['id'] ?? null);
        $this->authorizeTo($editing ? 'update product stock' : 'create product stock', ProductStock::class);
        abort_if($this->initialPriceLocked(), 403);

        $rules = [
            'stockForm.type' => ['required', Rule::in(StockType::all()->keys()->all())],
            'stockForm.stock' => ['nullable', 'numeric', 'min:0'],
            'stockForm.initial_price' => ['required', 'numeric', 'min:0', 'lte:stockForm.selling_price'],
            'stockForm.selling_price' => ['required', 'numeric', 'min:0', 'gte:stockForm.initial_price'],
        ];

        if ($this->enabled(ProductExpired::class)) {
            $rules['stockForm.expired'] = [
                'nullable',
                'date',
                'after:now',
            ];
        }

        $data = $this->validate($rules, [], [
            'stockForm.type' => __('Type'),
            'stockForm.stock' => __('Stock'),
            'stockForm.expired' => __('Expired'),
            'stockForm.initial_price' => __('Initial price'),
            'stockForm.selling_price' => __('Selling price'),
        ])['stockForm'];

        $product = $this->product;
        $data['stock'] = $data['stock'] ?? 0;
        $data['product_id'] = $product->id;

        if ($editing) {
            $stock = $product->stocks()->whereNull('purchasing_id')->findOrFail($this->stockForm['id']);
            $stockService->update($stock, $data);
        } else {
            $stockService->create([
                ...$data,
                'is_ready' => true,
            ]);
        }

        RecalculateEvent::dispatch(collect([$product]), []);

        unset($this->stockHistory, $this->stats, $this->product);
        $this->closeSheet();
        $this->toast($editing ? __('Saved') : __('Created'));
    }

    public function confirmDeleteStock(int $stockId): void
    {
        $this->confirmAction('deleteStock', [$stockId], __('Delete this stock entry?'));
    }

    public function deleteStock(int $stockId): void
    {
        $this->authorizeTo('delete product stock', ProductStock::class);

        $product = $this->product;
        $product->stocks()->whereNull('purchasing_id')->findOrFail($stockId)->delete();
        RecalculateEvent::dispatch(collect([$product]), []);

        unset($this->stockHistory, $this->stats, $this->product);
        $this->toast(__('Deleted'));
    }

    public function openPriceUnitSheet(?int $priceUnitId = null): void
    {
        abort_unless($this->canUpdate(), 403);

        $priceUnit = $priceUnitId ? $this->product->priceUnits()->findOrFail($priceUnitId) : null;

        $this->resetValidation();
        $this->priceUnitForm = [
            'id' => $priceUnit?->id,
            'stock' => $priceUnit ? (float) $priceUnit->stock : null,
            'unit' => $priceUnit->unit ?? '',
            'selling_price' => $priceUnit ? (float) $priceUnit->selling_price : null,
        ];
        $this->openSheet('product-price-unit');
    }

    public function savePriceUnit(): void
    {
        abort_unless($this->canUpdate(), 403);

        $rules = [
            'priceUnitForm.unit' => ['required', 'string', 'max:255'],
            'priceUnitForm.selling_price' => ['required', 'numeric', 'min:0'],
        ];

        if ($this->enabled(ProductStock::class)) {
            $rules['priceUnitForm.stock'] = [
                'required',
                'numeric',
                'min:0',
            ];
        }

        $data = $this->validate($rules, [], [
            'priceUnitForm.unit' => __('Unit'),
            'priceUnitForm.selling_price' => __('Selling price'),
            'priceUnitForm.stock' => __('Stock'),
        ])['priceUnitForm'];

        $id = $this->priceUnitForm['id'] ?? null;

        if ($id) {
            $this->product->priceUnits()->findOrFail($id)->update($data);
        } else {
            $this->product->priceUnits()->create($data);
        }

        unset($this->priceUnits);
        $this->closeSheet();
        $this->toast($id ? __('Saved') : __('Created'));
    }

    public function confirmDeletePriceUnit(int $priceUnitId): void
    {
        $this->confirmAction('deletePriceUnit', [$priceUnitId], __('Delete this price unit?'));
    }

    public function deletePriceUnit(int $priceUnitId): void
    {
        abort_unless($this->canUpdate(), 403);

        PriceUnit::query()->where('product_id', $this->recordId)->findOrFail($priceUnitId)->delete();

        unset($this->priceUnits);
        $this->toast(__('Deleted'));
    }

    public function restore(): void
    {
        abort_unless($this->product->trashed() && $this->allows('delete product'), 403);

        $this->product->restore();

        unset($this->product);
        $this->toast(__('Restored'));
    }

    public function confirmForceDelete(): void
    {
        $this->confirmAction('forceDeleteRecord', [], __('Delete :name permanently?', ['name' => $this->product->name]));
    }

    public function forceDeleteRecord(): void
    {
        abort_unless($this->product->trashed() && $this->allows('delete product'), 403);

        try {
            $this->product->forceDelete();
        } catch (QueryException) {
            $this->toastError(__('This product is still in use and cannot be deleted.'));

            return;
        }

        $this->flashToast(__('Deleted'));
        $this->redirect(route('app.products.index'), navigate: true);
    }

    protected function deletableQuery(): Builder
    {
        return Product::query();
    }

    protected function afterDelete(Model $record): void
    {
        $this->flashToast(__('Deleted'));
        $this->redirect(route('app.products.index'), navigate: true);
    }

    private function authorizeBarcode(): void
    {
        abort_unless($this->canUpdate() && $this->enabled(ProductBarcode::class), 403);
    }

    private function confirmAction(string $method, array $params, string $title): void
    {
        $this->dispatch('app-confirm',
            component: $this->getId(),
            method: $method,
            params: $params,
            title: $title,
            message: __('This cannot be undone.'),
            confirmLabel: __('Delete'),
            danger: true,
        );
    }

    public function showsInitialPrice(): bool
    {
        return $this->enabled(ProductInitialPrice::class);
    }

    public function render()
    {
        return view('livewire.app.products.show')->title($this->product->name);
    }
}
