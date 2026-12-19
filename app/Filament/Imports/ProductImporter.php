<?php

namespace App\Filament\Imports;

use App\Models\Company;
use App\Models\Tenants\Category;
use App\Models\Tenants\Product;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Database\Eloquent\Model;

class ProductImporter extends Importer
{
    protected static ?string $model = Product::class;

    public static function getColumns(): array
    {
        return [
            ImportColumn::make('name')
                ->requiredMapping()
                ->rules(['required', 'string', 'max:255']),
            ImportColumn::make('category')
                ->requiredMapping()
                ->rules(['required', 'string', 'max:255'])
                ->fillRecordUsing(fn () => null),
            ImportColumn::make('sku')
                ->rules(['nullable', 'string', 'max:255']),
            ImportColumn::make('barcode')
                ->rules(['nullable', 'string', 'max:255'])
                ->fillRecordUsing(fn () => null),
            ImportColumn::make('unit')
                ->rules(['nullable', 'string', 'max:50']),
            ImportColumn::make('stock')
                ->integer()
                ->rules(['nullable', 'integer', 'min:0']),
            ImportColumn::make('initial_price')
                ->numeric()
                ->rules(['nullable', 'numeric', 'min:0']),
            ImportColumn::make('selling_price')
                ->numeric()
                ->rules(['nullable', 'numeric', 'min:0']),
            ImportColumn::make('type')
                ->rules(['nullable', 'string', 'max:50']),
            ImportColumn::make('other_price')
                ->rules(['nullable', 'string'])
                ->fillRecordUsing(fn () => null),
        ];
    }

    public function resolveRecord(): ?Model
    {
        $sku = trim((string) ($this->data['sku'] ?? ''));

        if ($sku !== '') {
            return Product::query()->firstOrNew(['sku' => $sku]);
        }

        $name = trim((string) ($this->data['name'] ?? ''));

        if ($name === '') {
            return null;
        }

        $category = $this->resolveCategory($this->data['category'] ?? null);

        return Product::query()->firstOrNew([
            'name' => $name,
            'category_id' => $category->getKey(),
        ]);
    }

    public function __invoke(array $data): void
    {
        $this->applyImportCompany();

        parent::__invoke($data);
    }

    public function beforeFill(): void
    {
        $this->data['category_id'] = $this->resolveCategory($this->data['category'] ?? null)->getKey();

        if (blank($this->data['type'] ?? null)) {
            $this->data['type'] = 'product';
        }

        if (blank($this->data['stock'] ?? null)) {
            $this->data['stock'] = 0;
        }

        if (blank($this->data['unit'] ?? null)) {
            $this->data['unit'] = 'PCS';
        }
    }

    /**
     * An import runs outside a request, so no company is current: the tenant
     * scope would write company_id 0 and the rows would stay invisible to every
     * shop. The company is the one that was active when the import was started,
     * passed through the action options. A user may belong to several shops, so
     * their default company is not necessarily the one they were looking at.
     */
    private function applyImportCompany(): void
    {
        $companyId = $this->options['company_id'] ?? null;

        if (! $companyId) {
            $user = $this->import->user;

            if (! $user) {
                throw new \RuntimeException(__('The import has no user, so its company is unknown.'));
            }

            $companyId = $user->default_company_id
                ?? $user->companies()->value('companies.id');
        }

        if (! $companyId) {
            throw new \RuntimeException(__('The importing user belongs to no company.'));
        }

        if (Company::currentId() !== (int) $companyId) {
            Company::find($companyId)?->makeCurrent();
        }
    }

    public function fillRecord(): void
    {
        $attributes = [
            'name' => $this->data['name'],
            'category_id' => $this->data['category_id'],
            'sku' => $this->data['sku'] ?? null,
            'unit' => $this->data['unit'] ?? 'PCS',
            'initial_price' => $this->data['initial_price'] ?? 0,
            'selling_price' => $this->data['selling_price'] ?? 0,
            'type' => $this->data['type'] ?? 'product',
        ];

        if (! $this->record->exists) {
            $attributes['stock'] = $this->data['stock'] ?? 0;
        }

        $this->record->fill($attributes);
    }

    public function afterSave(): void
    {
        $this->syncBarcode();
        $this->syncOtherPrice();
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        $body = __('Imported :count product(s).', ['count' => number_format($import->successful_rows)]);

        if ($failedRowsCount = $import->getFailedRowsCount()) {
            $body .= ' '.__(':count row(s) failed and can be downloaded.', ['count' => number_format($failedRowsCount)]);
        }

        return $body;
    }

    private function resolveCategory(?string $name): Category
    {
        $name = trim((string) $name);

        return Category::query()->firstOrCreate([
            'name' => $name === '' ? 'Uncategorized' : $name,
        ]);
    }

    /**
     * The observer gives every new product a fallback barcode. An imported
     * code replaces that fallback, so a scan finds one code and not two. Any
     * other code the product already carries is kept: a product may hold
     * several scan codes, and an import is not the place to drop them.
     */
    private function syncBarcode(): void
    {
        $barcode = trim((string) ($this->data['barcode'] ?? ''));

        if ($barcode === '') {
            return;
        }

        /** @var Product $product */
        $product = $this->record;

        $product->barcodes()
            ->where('description', __('Auto-generated code'))
            ->where('code', '!=', $barcode)
            ->delete();

        $product->barcodes()->updateOrCreate(
            ['code' => $barcode],
            [
                'type' => 'primary',
                'description' => __('Imported barcode'),
                'is_active' => true,
            ],
        );
    }

    /**
     * `other_price` is a single cell holding price, unit and stock separated by
     * commas. A short cell is skipped instead of raising an undefined index.
     * A unit the product already has is updated, so re-importing the same file
     * does not pile up duplicate unit choices.
     */
    private function syncOtherPrice(): void
    {
        $raw = trim((string) ($this->data['other_price'] ?? ''));

        if ($raw === '') {
            return;
        }

        $segments = array_map('trim', explode(',', $raw));

        if (count($segments) < 2) {
            return;
        }

        [$price, $unit] = $segments;
        $stock = $segments[2] ?? 1;

        if (! is_numeric($price) || $unit === '') {
            return;
        }

        /** @var Product $product */
        $product = $this->record;

        $product->priceUnits()->updateOrCreate(
            ['unit' => $unit],
            [
                'selling_price' => $price,
                'stock' => is_numeric($stock) ? $stock : 1,
            ],
        );
    }
}
