<?php

namespace App\Livewire\App\StockOpnames;

use App\Constants\StockOpnameStatus;
use App\Features\StockOpname as StockOpnameFeature;
use App\Livewire\App\Concerns\ConfirmsDeletion;
use App\Livewire\App\Concerns\SearchesProducts;
use App\Livewire\App\Screen;
use App\Models\Tenants\Product;
use App\Models\Tenants\StockOpname;
use App\Models\Tenants\StockOpnameItem;
use App\Services\Tenants\StockOpnameItemService;
use App\Services\Tenants\StockOpnameService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * ViewStockOpname: status / PIC / date, the update-status action (approve
 * needs "approve stock opname"), edit and delete while not approved, adding
 * items by scanning a barcode, and the StockOpnameItems relation manager.
 *
 * @property-read StockOpname $stockOpname
 */
class Show extends Screen
{
    /** @use ConfirmsDeletion<StockOpname> */
    use ConfirmsDeletion;
    use SearchesProducts;
    use WithFileUploads;

    public const ADJUSTMENT_TYPES = [
        'broken',
        'lost',
        'expired',
        'manual_input',
        'match',
    ];

    protected string|array|null $permission = 'read stock opname';

    protected ?string $feature = StockOpnameFeature::class;

    public int $recordId;

    public string $status = '';

    public string $scanCode = '';

    /** @var array<string, mixed> */
    public array $itemForm = [];

    /** @var TemporaryUploadedFile|null */
    public $attachment = null;

    public function mount(int $record): void
    {
        $this->recordId = $record;
        $this->stockOpname;
    }

    #[Computed]
    public function stockOpname(): StockOpname
    {
        return StockOpname::query()->findOrFail($this->recordId);
    }

    #[Computed]
    public function items(): Collection
    {
        return $this->stockOpname->stockOpnameItems()->with('product')->latest()->latest('id')->get();
    }

    public function isApproved(): bool
    {
        return $this->stockOpname->status === StockOpnameStatus::approved;
    }

    public function isPic(): bool
    {
        return (int) $this->stockOpname->user_id === (int) auth()->id();
    }

    public function canUpdate(): bool
    {
        return ! $this->isApproved() && Gate::allows('update', $this->stockOpname);
    }

    public function canDeleteOpname(): bool
    {
        return ! $this->isApproved() && Gate::allows('delete', $this->stockOpname);
    }

    /**
     * @return array<string, string>
     */
    public function statusOptions(): array
    {
        $options = [
            StockOpnameStatus::pending => __('Pending'),
            StockOpnameStatus::reviewing => __('Reviewing'),
        ];

        if ($this->allows('approve stock opname')) {
            $options[StockOpnameStatus::approved] = __('Approved');
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    public function adjustmentTypes(): array
    {
        return [
            'broken' => __('Broken'),
            'lost' => __('Lost'),
            'expired' => __('Expired'),
            'manual_input' => __('Manual Input'),
            'match' => __('Match'),
        ];
    }

    public function openStatusSheet(): void
    {
        abort_unless($this->canUpdate(), 403);

        $this->resetValidation();
        $this->status = $this->stockOpname->status;
        $this->openSheet('stock-opname-status');
    }

    public function updateStatus(StockOpnameService $service): void
    {
        abort_unless($this->canUpdate(), 403);

        $this->validate(
            ['status' => ['required', Rule::in(array_keys($this->statusOptions()))]],
            [],
            ['status' => __('Status')],
        );

        $stockOpname = $this->stockOpname;

        if ($this->status === StockOpnameStatus::approved && $stockOpname->stockOpnameItems()->doesntExist()) {
            $this->toastError(__('Stock Opname Item is required'));

            return;
        }

        $service->updateStatus($stockOpname, $this->status);

        unset($this->stockOpname, $this->items);
        $this->closeSheet();
        $this->toast(__('Status updated'));
    }

    /**
     * ViewStockOpname::storeProductUsingBarcode(): one scan counts one more
     * unit of the product found by barcode or SKU.
     */
    public function addByBarcode(?string $code = null): void
    {
        $code = trim((string) ($code ?? $this->scanCode));
        $this->scanCode = '';

        if ($code === '') {
            return;
        }

        if ($this->isApproved()) {
            $this->toastError(__('This stock opname has been approved'));

            return;
        }

        $stockOpname = $this->stockOpname;

        if (! $this->isPic()) {
            $this->toastError(__('PIC should be same with logged user'));

            return;
        }

        $product = Product::findByBarcodeOrSku($code);

        if (! $product) {
            $this->toastError(__('Product not found'));

            return;
        }

        $item = $stockOpname->stockOpnameItems()->where('product_id', $product->id)->first() ?? new StockOpnameItem;
        $actualStock = $item->exists ? $item->actual_stock + 1 : 1;

        $item->fill([
            'current_stock' => $product->stock,
            'actual_stock' => $actualStock,
            'missing_stock' => $product->stock - $actualStock,
            'adjustment_type' => 'manual_input',
        ]);
        $item->product()->associate($product);
        $item->stockOpname()->associate($stockOpname);
        $item->save();

        unset($this->items);
        $this->toast(__(':product counted: :qty', [
            'product' => $product->name,
            'qty' => (float) $actualStock,
        ]));
    }

    public function openItemSheet(?int $itemId = null): void
    {
        $this->authorizeItems();

        $item = $itemId ? $this->stockOpname->stockOpnameItems()->with('product')->findOrFail($itemId) : null;

        $this->resetValidation();
        $this->attachment = null;
        $this->itemForm = [
            'id' => $item?->id,
            'product_id' => $item?->product_id,
            'product_name' => $item?->product?->name,
            'current_stock' => $item ? (float) $item->current_stock : null,
            'adjustment_type' => $item->adjustment_type ?? 'broken',
            'actual_stock' => $item ? (float) $item->actual_stock : null,
            'missing_stock' => $item ? (float) $item->missing_stock : null,
            'attachment' => $item?->attachment,
        ];
        $this->openSheet('stock-opname-item');
    }

    public function selectProduct(int $productId): void
    {
        $this->authorizeItems();

        $product = Product::query()->findOrFail($productId);

        $this->itemForm['product_id'] = $product->id;
        $this->itemForm['product_name'] = $product->name;
        $this->itemForm['current_stock'] = (float) $product->stock;
        $this->recalculateMissing();
    }

    public function updatedItemFormProductId(mixed $value): void
    {
        if (blank($value)) {
            $this->itemForm['product_id'] = null;
            $this->itemForm['product_name'] = null;
            $this->itemForm['current_stock'] = null;
            $this->itemForm['missing_stock'] = null;

            return;
        }

        $this->selectProduct((int) $value);
    }

    public function selectProductByCode(string $code): void
    {
        $product = Product::findByBarcodeOrSku(trim($code));

        if (! $product) {
            $this->toastError(__('Product not found'));

            return;
        }

        $this->selectProduct($product->getKey());
    }

    public function updatedItemFormActualStock(): void
    {
        $this->recalculateMissing();
    }

    public function saveItem(StockOpnameItemService $service): void
    {
        $this->authorizeItems();

        $data = $this->validate([
            'itemForm.product_id' => ['required', 'integer', fn ($attribute, $value, $fail) => Product::query()->whereKey($value)->exists() ? null : $fail(__('Product not found'))],
            'itemForm.adjustment_type' => ['required', Rule::in(self::ADJUSTMENT_TYPES)],
            'itemForm.actual_stock' => ['required', 'numeric'],
            'attachment' => ['nullable', 'image', 'max:5120'],
        ], [], [
            'itemForm.product_id' => __('Product'),
            'itemForm.adjustment_type' => __('Adjustment type'),
            'itemForm.actual_stock' => __('Actual stock'),
            'attachment' => __('Attachment'),
        ]);

        $form = $data['itemForm'];
        $item = filled($this->itemForm['id'] ?? null)
            ? $this->stockOpname->stockOpnameItems()->findOrFail($this->itemForm['id'])
            : new StockOpnameItem;

        $product = Product::query()->findOrFail($form['product_id']);
        $currentStock = $item->exists && (int) $item->product_id === (int) $product->id ? (float) $item->current_stock : (float) $product->stock;

        $values = [
            'product_id' => $product->id,
            'current_stock' => $currentStock,
            'adjustment_type' => $form['adjustment_type'],
            'actual_stock' => $form['actual_stock'],
            'missing_stock' => $currentStock - (float) $form['actual_stock'],
        ];

        if ($this->attachment instanceof TemporaryUploadedFile) {
            $values['attachment'] = $this->attachment->store('stock-opname', config('filesystems.upload_disk'));
        }

        if ($item->exists) {
            $service->update($item, $values);
        } else {
            $item->fill($values);
            $item->stockOpname()->associate($this->stockOpname);
            $item->save();
        }

        $this->attachment = null;
        unset($this->items);
        $this->closeSheet();
        $this->toast($item->wasRecentlyCreated ? __('Created') : __('Saved'));
    }

    public function confirmDeleteItem(int $itemId): void
    {
        $this->dispatch('app-confirm',
            component: $this->getId(),
            method: 'deleteItem',
            params: [$itemId],
            title: __('Delete this item?'),
            message: __('This cannot be undone.'),
            confirmLabel: __('Delete'),
            danger: true,
        );
    }

    public function deleteItem(int $itemId): void
    {
        $this->authorizeItems();

        $this->stockOpname->stockOpnameItems()->findOrFail($itemId)->delete();

        unset($this->items);
        $this->toast(__('Deleted'));
    }

    public function attachmentUrl(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        return str_starts_with($path, 'http') ? $path : Storage::disk(config('filesystems.upload_disk'))->url($path);
    }

    protected function deletableQuery(): Builder
    {
        return StockOpname::query();
    }

    /**
     * @param  StockOpname  $record
     */
    protected function canDelete(Model $record): bool
    {
        return $record->status !== StockOpnameStatus::approved && Gate::allows('delete', $record);
    }

    /**
     * @param  StockOpname  $record
     */
    protected function performDelete(Model $record): void
    {
        if ((int) $record->user_id !== (int) auth()->id()) {
            throw new DomainException(__('PIC should be same with logged user'));
        }

        (new StockOpnameService)->delete($record);
    }

    protected function afterDelete(Model $record): void
    {
        $this->flashToast(__('Deleted'));
        $this->redirect(route('app.stock-opnames.index'), navigate: true);
    }

    private function recalculateMissing(): void
    {
        $current = $this->itemForm['current_stock'] ?? null;
        $actual = $this->itemForm['actual_stock'] ?? null;

        $this->itemForm['missing_stock'] = is_numeric($current) && is_numeric($actual) ? (float) $current - (float) $actual : null;
    }

    private function authorizeItems(): void
    {
        abort_if($this->isApproved(), 403);
    }

    public function render()
    {
        return view('livewire.app.stock-opnames.show')->title('#'.$this->stockOpname->number);
    }
}
