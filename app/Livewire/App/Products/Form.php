<?php

namespace App\Livewire\App\Products;

use App\Features\ProductBarcode;
use App\Features\ProductExpired;
use App\Features\ProductInitialPrice;
use App\Features\ProductSku;
use App\Features\ProductStock;
use App\Features\ProductType;
use App\Livewire\App\Concerns\SecuresInitialPrice;
use App\Livewire\App\FormScreen;
use App\Models\Tenants\Category;
use App\Models\Tenants\Product;
use App\Rules\UniqueBarcode;
use App\Services\Tenants\ProductService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * ProductResource create / edit (HasProductForm + CreateProduct / EditProduct):
 * photos (multiple hero images), name, barcodes, SKU, category (with inline create), opening stock and
 * expiry on create, unit, initial and selling price, type and non-stock, each
 * behind the same Pennant flag as the Filament field.
 *
 * @extends FormScreen<Product>
 */
class Form extends FormScreen
{
    use SecuresInitialPrice;
    use WithFileUploads;

    public const BARCODE_TYPES = [
        'primary',
        'secondary',
        'internal',
        'supplier',
        'other',
    ];

    /** @var array<int, TemporaryUploadedFile> */
    public array $photos = [];

    /** @var array<int, string> */
    public array $images = [];

    public string $newCategoryName = '';

    protected string|array|null $permission = 'read product';

    protected function model(): string
    {
        return Product::class;
    }

    public function mount(int|string|null $record = null): void
    {
        parent::mount($record);

        $this->images = $this->record?->hero_images ?? [];
    }

    public function save(): void
    {
        $this->validate(
            [
                'photos' => ['array'],
                'photos.*' => ['image'],
            ],
            [],
            [
                'photos' => __('Photos'),
                'photos.*' => __('Photo'),
            ],
        );

        parent::save();
    }

    public function removeImage(string $path): void
    {
        $this->images = array_values(array_filter($this->images, fn (string $image) => $image !== $path));
    }

    /**
     * @return array<int, array{id: string, url: string}>
     */
    public function savedImages(): array
    {
        $disk = Storage::disk(config('filesystems.upload_disk'));

        return array_map(fn (string $path) => [
            'id' => $path,
            'url' => Str::startsWith($path, [
                'http://',
                'https://',
            ]) ? $path : $disk->url($path),
        ], $this->images);
    }

    public function enabled(string $feature): bool
    {
        return (bool) feature($feature);
    }

    public function showsInitialPrice(): bool
    {
        return $this->enabled(ProductInitialPrice::class) && ! ($this->isEditing() && $this->initialPriceLocked());
    }

    public function stockDisabled(): bool
    {
        return (bool) ($this->form['is_non_stock'] ?? false) || ($this->form['type'] ?? 'product') === 'service';
    }

    public function updatedFormIsNonStock(mixed $value): void
    {
        if ($value) {
            $this->form['stock'] = 0;
        }
    }

    public function updatedFormType(mixed $value): void
    {
        if ($value === 'service') {
            $this->form['stock'] = 0;
        }
    }

    public function addBarcode(): void
    {
        $this->form['barcodes'][] = [
            'id' => null,
            'code' => '',
            'type' => 'primary',
            'description' => '',
            'is_active' => true,
        ];
    }

    public function removeBarcode(int $index): void
    {
        unset($this->form['barcodes'][$index]);
        $this->form['barcodes'] = array_values($this->form['barcodes']);
        $this->resetValidation();
    }

    public function createCategory(): void
    {
        $this->authorizeTo('create category');

        $this->validate(['newCategoryName' => ['required', 'string', 'max:255']], [], ['newCategoryName' => __('Name')]);

        $category = Category::create(['name' => $this->newCategoryName]);

        $this->form['category_id'] = $category->getKey();
        $this->newCategoryName = '';
        unset($this->categories);

        $this->closeSheet();
        $this->toast(__('Category created'));
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function categories(): array
    {
        return Category::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @return array<string, string>
     */
    public function barcodeTypes(): array
    {
        return [
            'primary' => __('Primary'),
            'secondary' => __('Secondary'),
            'internal' => __('Intern'),
            'supplier' => __('Suplier'),
            'other' => __('Other'),
        ];
    }

    protected function rules(): array
    {
        $creating = ! $this->isEditing();

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['required', 'integer', fn ($attribute, $value, $fail) => Category::query()->whereKey($value)->exists() ? null : $fail(__('validation.exists', ['attribute' => __('Category')]))],
            'unit' => ['required', 'string', 'max:255'],
            'selling_price' => ['required', 'numeric', 'min:0'],
        ];

        if ($this->enabled(ProductSku::class)) {
            $rules['sku'] = [
                'nullable',
                'string',
                'max:255',
            ];
        }

        if ($this->enabled(ProductStock::class)) {
            $rules['is_non_stock'] = ['boolean'];

            if ($creating) {
                $rules['stock'] = [
                    Rule::requiredIf(fn () => ! $this->stockDisabled()),
                    'nullable',
                    'numeric',
                    'min:0',
                ];
            }
        }

        if ($creating && $this->enabled(ProductExpired::class)) {
            $rules['expired'] = [
                'required',
                'date',
                'after:now',
            ];
        }

        if ($this->showsInitialPrice()) {
            $rules['initial_price'] = [
                'required',
                'numeric',
                'min:0',
                'lte:form.selling_price',
            ];
            $rules['selling_price'][] = 'gte:form.initial_price';
        }

        if ($this->enabled(ProductType::class)) {
            $rules['type'] = [
                'required',
                Rule::in([
                    'product',
                    'service',
                ]),
            ];
        }

        if ($this->enabled(ProductBarcode::class)) {
            $rules['barcodes'] = ['array'];
            $rules['barcodes.*.code'] = [
                'required',
                'string',
                'max:255',
                'distinct',
            ];
            $rules['barcodes.*.type'] = [
                'required',
                Rule::in(self::BARCODE_TYPES),
            ];
            $rules['barcodes.*.description'] = [
                'nullable',
                'string',
                'max:255',
            ];
            $rules['barcodes.*.is_active'] = ['boolean'];
            $rules['barcodes.*.id'] = [
                'nullable',
                'integer',
            ];

            $ownIds = $this->isEditing() ? $this->record->barcodes()->pluck('id')->all() : [];

            foreach (array_keys($this->form['barcodes'] ?? []) as $index) {
                $id = $this->form['barcodes'][$index]['id'] ?? null;
                $rules["barcodes.{$index}.code"] = [new UniqueBarcode(in_array($id, $ownIds) ? (int) $id : null)];
            }
        }

        return $rules;
    }

    protected function labels(): array
    {
        $labels = [
            'name' => __('Name'),
            'category_id' => __('Category'),
            'unit' => __('Unit'),
            'selling_price' => __('Selling price'),
            'initial_price' => __('Initial price'),
            'sku' => __('Sku'),
            'stock' => __('Stock'),
            'expired' => __('Expired'),
            'type' => __('Type'),
            'is_non_stock' => __('Non stock'),
            'barcodes.*.code' => __('Barcode'),
            'barcodes.*.type' => __('Type'),
            'barcodes.*.description' => __('Description'),
        ];

        foreach (array_keys($this->form['barcodes'] ?? []) as $index) {
            $labels["barcodes.{$index}.code"] = __('Barcode');
        }

        return $labels;
    }

    protected function defaults(): array
    {
        return [
            'name' => '',
            'category_id' => null,
            'unit' => '',
            'selling_price' => null,
            'initial_price' => 0,
            'sku' => '',
            'stock' => 0,
            'expired' => null,
            'type' => 'product',
            'is_non_stock' => false,
            'barcodes' => [],
        ];
    }

    protected function fillFrom(Model $record): array
    {
        return [
            'name' => $record->name,
            'category_id' => $record->category_id,
            'unit' => $record->unit,
            'selling_price' => (float) $record->selling_price,
            'initial_price' => $this->showsInitialPrice() ? (float) $record->initial_price : null,
            'sku' => $record->sku,
            'type' => $record->type ?? 'product',
            'is_non_stock' => (bool) $record->is_non_stock,
            'barcodes' => $record->barcodes()->orderBy('id')->get()->map(fn ($barcode) => [
                'id' => $barcode->id,
                'code' => $barcode->code,
                'type' => $barcode->type,
                'description' => $barcode->description,
                'is_active' => (bool) $barcode->is_active,
            ])->all(),
        ];
    }

    protected function initialPriceUnlocked(): void
    {
        if ($this->isEditing()) {
            $this->form['initial_price'] = (float) $this->record->initial_price;
        }
    }

    protected function persist(array $data, ?Model $record): Model
    {
        $barcodes = $data['barcodes'] ?? null;
        $expired = $data['expired'] ?? null;
        unset($data['barcodes'], $data['expired']);

        if (array_key_exists('sku', $data) && blank($data['sku'])) {
            $data['sku'] = $record?->sku;
        }

        if (($data['is_non_stock'] ?? false) || ($data['type'] ?? null) === 'service') {
            $data['stock'] = 0;
        }

        if ($record) {
            $product = $record;
            $product->update($data);
        } else {
            $product = Product::create($data);

            if ($expired && $stock = $product->stocks()->first()) {
                $stock->expired = $expired;
                $stock->save();
            }
        }

        if ($barcodes !== null && ($record || $barcodes !== [])) {
            $this->syncBarcodes($product, $barcodes);
        }

        $this->syncImages($product);

        return $product;
    }

    protected function savedMessage(bool $created): string
    {
        return match (true) {
            ! $created && $this->enabled(ProductInitialPrice::class) && $this->initialPriceLocked() => $this->hiddenInitialPriceNotice(),
            default => parent::savedMessage($created),
        };
    }

    protected function redirectTo(Model $record): string
    {
        return route('app.products.show', ['record' => $record->getKey()]);
    }

    /**
     * Same as CreateProduct / EditProduct::afterSave(): the form's codes
     * replace the product's barcodes (and the observer's fallback code).
     *
     * @param  array<int, array<string, mixed>>  $barcodes
     */
    private function syncBarcodes(Product $product, array $barcodes): void
    {
        $product->barcodes()->delete();

        foreach ($barcodes as $barcode) {
            if (filled($barcode['code'] ?? null)) {
                $product->barcodes()->create([
                    'code' => $barcode['code'],
                    'type' => $barcode['type'] ?? 'primary',
                    'description' => $barcode['description'] ?: null,
                    'is_active' => (bool) ($barcode['is_active'] ?? true),
                ]);
            }
        }
    }

    /**
     * Same as the Filament hero_images FileUpload (multiple, upload disk,
     * "product" directory): removed images go through
     * ProductService::handleDeleteUploadedFile(), new ones are stored and
     * registered with their original name through handleCreateUploadedFile(),
     * and hero_images keeps the saved order followed by the new files.
     */
    private function syncImages(Product $product): void
    {
        $service = new ProductService;
        $previous = $product->hero_images;
        $kept = array_values(array_intersect($this->images, $previous));
        $removed = array_values(array_diff($previous, $kept));

        if ($removed !== []) {
            $service->handleDeleteUploadedFile($removed);
        }

        $uploads = [];

        foreach ($this->photos as $photo) {
            if ($photo instanceof TemporaryUploadedFile) {
                $uploads[$photo->store('product', config('filesystems.upload_disk'))] = $photo->getClientOriginalName();
            }
        }

        $added = $uploads === [] ? [] : $service->handleCreateUploadedFile($uploads);
        $images = [
            ...$kept,
            ...$added,
        ];

        if ($images !== $previous) {
            $product->hero_images = $images;
            $product->save();
        }
    }

    public function render()
    {
        return view('livewire.app.products.form')
            ->title($this->isEditing() ? __('Edit product') : __('New product'));
    }
}
