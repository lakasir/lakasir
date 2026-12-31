<?php

namespace App\Livewire\App\Purchasings;

use App\Constants\PurchasingStatus;
use App\Events\RecalculateEvent;
use App\Features\ProductExpired;
use App\Features\Purchasing as PurchasingFeature;
use App\Livewire\App\Concerns\ConfirmsDeletion;
use App\Livewire\App\Concerns\SearchesProducts;
use App\Livewire\App\Concerns\SecuresInitialPrice;
use App\Livewire\App\Screen;
use App\Models\Tenants\Product;
use App\Models\Tenants\Purchasing;
use App\Services\Tenants\PurchasingService;
use App\Services\Tenants\StockService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;

/**
 * @property-read Purchasing $purchasing
 */
class Show extends Screen
{
    /** @use ConfirmsDeletion<Purchasing> */
    use ConfirmsDeletion;
    use SearchesProducts;
    use SecuresInitialPrice;

    protected string|array|null $permission = 'read purchasing';

    protected ?string $feature = PurchasingFeature::class;

    public int $recordId;

    public string $status = '';

    public ?int $editingStockId = null;

    /** @var array<string, mixed> */
    public array $item = [];

    public string $barcode = '';

    public function mount(int $record): void
    {
        $this->recordId = $record;
        $this->status = (string) $this->purchasing->status;
    }

    #[Computed]
    public function purchasing(): Purchasing
    {
        return Purchasing::query()->with([
            'supplier',
            'paymentMethod',
            'stocks.product',
        ])->findOrFail($this->recordId);
    }

    public function isApproved(): bool
    {
        return $this->purchasing->status === PurchasingStatus::approved;
    }

    public function canChangeItems(): bool
    {
        return ! $this->isApproved();
    }

    public function canUpdate(): bool
    {
        return ! $this->isApproved() && Gate::allows('update', $this->purchasing);
    }

    public function canDeletePurchasing(): bool
    {
        return ! $this->isApproved() && Gate::allows('delete', $this->purchasing);
    }

    public function expiredEnabled(): bool
    {
        return (bool) feature(ProductExpired::class);
    }

    /**
     * @return array<string, string>
     */
    public function statusOptions(): array
    {
        return PurchasingPresenter::statusOptions($this->allows('approve purchasing'));
    }

    public function imageUrl(): ?string
    {
        $path = $this->purchasing->image;

        return $path ? Storage::disk(config('filesystems.upload_disk'))->url($path) : null;
    }

    public function openStatusSheet(): void
    {
        abort_if($this->isApproved(), 403);
        $this->status = (string) $this->purchasing->status;
        $this->resetValidation();
        $this->openSheet('status');
    }

    public function updateStatus(PurchasingService $service): void
    {
        abort_if($this->isApproved(), 403);

        $this->validate(
            ['status' => ['required', Rule::in(array_keys($this->statusOptions()))]],
            [],
            ['status' => __('Status')],
        );

        $purchasing = $this->purchasing;

        if ($purchasing->stocks->isEmpty()) {
            $this->toastError(__('Stocks is empty'));

            return;
        }

        $service->updateStatus($purchasing, $this->status);
        session()->forget('filament.notifications');

        $this->refreshRecord();
        $this->closeSheet();
        $this->toast(__('Status updated'));
    }

    public function togglePaid(): void
    {
        $purchasing = $this->purchasing;
        $purchasing->payment_status = ! $purchasing->payment_status;
        $purchasing->save();

        $this->refreshRecord();
        $this->toast($purchasing->payment_status ? __('Marked as paid') : __('Marked as unpaid'));
    }

    protected function productOptionPrice(Product $product): ?string
    {
        return price_format((float) ($this->initialPriceLocked() ? $product->selling_price : $product->initial_price));
    }

    public function updatedItemProductId(mixed $value): void
    {
        if (blank($value)) {
            $this->clearProduct();

            return;
        }

        $this->selectProduct((int) $value);
    }

    public function selectProductByCode(string $code): void
    {
        $product = Product::findByBarcodeOrSku(trim($code));

        if (! $product) {
            $this->toast(__('Product not found'), 'warning');

            return;
        }

        $this->selectProduct($product->getKey());
    }

    #[Computed]
    public function selectedProduct(): ?Product
    {
        return filled($this->item['product_id'] ?? null) ? Product::find($this->item['product_id']) : null;
    }

    public function openAddItem(): void
    {
        abort_unless($this->canChangeItems(), 403);

        $this->editingStockId = null;
        $this->item = [
            'product_id' => null,
            'stock' => 1,
            'expired' => null,
            'initial_price' => null,
            'selling_price' => null,
        ];
        $this->resetValidation();
        $this->openSheet('item');
    }

    public function openEditItem(int $stockId): void
    {
        abort_unless($this->canChangeItems(), 403);

        $stock = $this->purchasing->stocks()->findOrFail($stockId);
        $this->editingStockId = $stock->getKey();
        $this->item = [
            'product_id' => $stock->product_id,
            'stock' => (float) $stock->init_stock,
            'expired' => $stock->expired ? Carbon::parse($stock->expired)->toDateString() : null,
            'initial_price' => $this->initialPriceLocked() ? null : (float) $stock->initial_price,
            'selling_price' => (float) $stock->selling_price,
        ];
        $this->resetValidation();
        $this->openSheet('item');
    }

    public function selectProduct(int $productId): void
    {
        $product = Product::findOrFail($productId);
        $this->item['product_id'] = $product->getKey();
        $this->item['initial_price'] = $this->initialPriceLocked() ? null : (float) $product->initial_price;
        $this->item['selling_price'] = (float) $product->selling_price;
        unset($this->selectedProduct);
    }

    public function clearProduct(): void
    {
        $this->item['product_id'] = null;
        unset($this->selectedProduct);
    }

    public function saveItem(StockService $stockService, PurchasingService $purchasingService): void
    {
        abort_unless($this->canChangeItems(), 403);

        $locked = $this->initialPriceLocked();
        $hiddenInitialPrice = $locked ? $this->hiddenInitialPrice() : null;

        $rules = [
            'item.product_id' => ['required', 'integer', 'exists:products,id'],
            'item.stock' => ['required', 'numeric', 'gt:0'],
            'item.selling_price' => ['required', 'numeric', 'min:0'],
        ];

        if (! $locked) {
            $rules['item.selling_price'][] = 'gte:item.initial_price';
            $rules['item.initial_price'] = [
                'required',
                'numeric',
                'min:0',
                'lte:item.selling_price',
            ];
        }

        if ($this->expiredEnabled()) {
            $rules['item.expired'] = [
                'nullable',
                'date',
                'after:now',
            ];
        }

        $data = $this->validate($rules, [], [
            'item.product_id' => __('Product'),
            'item.stock' => __('Stock'),
            'item.expired' => __('Expired'),
            'item.initial_price' => __('Initial price'),
            'item.selling_price' => __('Selling price'),
        ])['item'];

        if (! $this->expiredEnabled()) {
            unset($data['expired']);
        }

        if ($locked) {
            $data['initial_price'] = $hiddenInitialPrice;
        }

        $purchasing = $this->purchasing;

        DB::transaction(function () use ($data, $purchasing, $stockService, $purchasingService) {
            if ($this->editingStockId) {
                $stock = $purchasing->stocks()->findOrFail($this->editingStockId);
                $stockService->update($stock, $data);
            } else {
                $stock = $stockService->create($data, $purchasing);
            }

            $this->syncTotals($purchasingService);

            if ($stock->is_ready) {
                RecalculateEvent::dispatch(collect([$stock->product]), []);
            }
        });

        $created = ! $this->editingStockId;
        $this->editingStockId = null;
        $this->item = [];
        $this->refreshRecord();
        $this->closeSheet();
        $locked ? $this->toast($this->hiddenInitialPriceNotice()) : $this->toast($created ? __('Item added') : __('Saved'));
    }

    /**
     * While initial prices are locked the item sheet has no initial price
     * field: an edited item keeps its own, a new one takes the product's.
     */
    protected function hiddenInitialPrice(): ?float
    {
        if ($this->editingStockId) {
            return (float) $this->purchasing->stocks()->findOrFail($this->editingStockId)->initial_price;
        }

        $product = filled($this->item['product_id'] ?? null) ? Product::find($this->item['product_id']) : null;

        return $product ? (float) $product->initial_price : null;
    }

    protected function initialPriceUnlocked(): void
    {
        if ($this->item === []) {
            return;
        }

        $this->item['initial_price'] = $this->hiddenInitialPrice();
        $this->openSheet('item');
    }

    public function confirmDeleteItem(int $stockId): void
    {
        $stock = $this->purchasing->stocks->firstWhere('id', $stockId);

        $this->dispatch('app-confirm',
            component: $this->getId(),
            method: 'deleteItem',
            params: [$stockId],
            title: __('Delete :name?', ['name' => $stock?->product?->name ?? __('this item')]),
            message: __('This cannot be undone.'),
            confirmLabel: __('Delete'),
            danger: true,
        );
    }

    public function deleteItem(int $stockId, PurchasingService $purchasingService): void
    {
        abort_unless($this->canChangeItems(), 403);

        $stock = $this->purchasing->stocks()->with('product')->findOrFail($stockId);

        DB::transaction(function () use ($stock, $purchasingService) {
            $wasReady = $stock->is_ready;
            $product = $stock->product;
            $stock->delete();

            $this->syncTotals($purchasingService);

            if ($wasReady) {
                RecalculateEvent::dispatch(collect([$product]), []);
            }
        });

        $this->refreshRecord();
        $this->toast(__('Deleted'));
    }

    public function addByBarcode(StockService $stockService, PurchasingService $purchasingService): void
    {
        $code = trim($this->barcode);
        $this->barcode = '';

        if ($code === '') {
            return;
        }

        $purchasing = $this->purchasing;

        if ($this->isApproved()) {
            $this->toast(__('This purchasing has been approved'), 'warning');

            return;
        }

        if ((int) $purchasing->user_id !== (int) auth()->id()) {
            $this->toast(__('PIC should be same with logged user'), 'warning');

            return;
        }

        $product = Product::findByBarcodeOrSku($code);

        if (! $product) {
            $this->toast(__('Product not found'), 'warning');

            return;
        }

        DB::transaction(function () use ($purchasing, $product, $stockService, $purchasingService) {
            $existing = $purchasing->stocks()->where('product_id', $product->getKey())->first();

            if ($existing) {
                $qty = $existing->init_stock + 1;
                $stockService->update($existing, [
                    'init_stock' => $qty,
                    'stock' => $qty,
                    'product_id' => $product->getKey(),
                ], $purchasing);
            } else {
                $stockService->create([
                    'init_stock' => 1,
                    'stock' => 1,
                    'product_id' => $product->getKey(),
                    'initial_price' => $product->initial_price,
                    'selling_price' => $product->selling_price,
                ], $purchasing);
            }

            $this->syncTotals($purchasingService);
        });

        $this->refreshRecord();
        $this->toast(__(':name added', ['name' => $product->name]));
    }

    protected function syncTotals(PurchasingService $purchasingService): void
    {
        $fresh = Purchasing::query()->with('stocks')->findOrFail($this->recordId);
        $purchasingService->update($fresh->getKey(), $purchasingService->getUpdatedPrice($fresh));
    }

    protected function refreshRecord(): void
    {
        unset($this->purchasing);
        $this->status = (string) $this->purchasing->status;
    }

    protected function deletableQuery(): Builder
    {
        return Purchasing::query();
    }

    /**
     * @param  Purchasing  $record
     */
    protected function canDelete(Model $record): bool
    {
        return $record->status !== PurchasingStatus::approved && Gate::allows('delete', $record);
    }

    protected function afterDelete(Model $record): void
    {
        $this->flashToast(__('Deleted'));
        $this->redirect(route('app.purchasings.index'), navigate: true);
    }

    public function render()
    {
        return view('livewire.app.purchasings.show')->title('#'.$this->purchasing->number);
    }
}
