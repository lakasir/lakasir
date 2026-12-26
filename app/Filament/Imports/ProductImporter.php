<?php

namespace App\Filament\Imports;

use App\Models\Company;
use App\Models\Tenants\Category;
use App\Models\Tenants\Product;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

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
                ->castStateUsing(fn (mixed $originalState): mixed => self::parseNumber($originalState))
                ->rules(['nullable', 'integer', 'min:0']),
            ImportColumn::make('initial_price')
                ->castStateUsing(fn (mixed $originalState): mixed => self::parseNumber($originalState))
                ->rules(['nullable', 'numeric', 'min:0']),
            ImportColumn::make('selling_price')
                ->castStateUsing(fn (mixed $originalState): mixed => self::parseNumber($originalState))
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

    /**
     * Only a mapped column with a value changes a product; a new product gets
     * the defaults for the rest.
     */
    public function fillRecord(): void
    {
        $defaults = [
            'sku' => null,
            'unit' => 'PCS',
            'initial_price' => 0,
            'selling_price' => 0,
            'type' => 'product',
            'stock' => 0,
        ];
        $given = array_filter(
            Arr::only($this->data, array_keys($defaults)),
            fn (mixed $value, string $column): bool => filled($value) && filled($this->columnMap[$column] ?? null),
            ARRAY_FILTER_USE_BOTH,
        );

        $this->record->fill(array_merge(
            $this->record->exists ? Arr::except($given, 'stock') : array_merge($defaults, $given),
            Arr::only($this->data, [
                'name',
                'category_id',
            ]),
        ));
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

    /**
     * A number as a shop writes it: 15000, 15.000, Rp 1.500.000,50 or
     * 1,500,000.50. Three digits after a separator are thousands. A number that
     * fits none of these refuses the row instead of storing a wrong price.
     *
     * @throws ValidationException
     */
    private static function parseNumber(mixed $value): mixed
    {
        if (! is_string($value) || trim($value) === '') {
            return is_string($value) ? null : $value;
        }

        $number = (string) preg_replace('/^(rp\.?|idr)\s*/i', '', trim($value));

        return match (1) {
            preg_match('/^[1-9]\d{0,2}(\.\d{3})+(,\d+)?$/', $number) => (float) str_replace(['.', ','], ['', '.'], $number),
            preg_match('/^[1-9]\d{0,2}(,\d{3})+(\.\d+)?$/', $number) => (float) str_replace(',', '', $number),
            preg_match('/^(\d+|\d+[.,]\d{1,2}|\d{4,}[.,]\d+)$/', $number) => (float) str_replace(',', '.', $number),
            default => throw ValidationException::withMessages([
                'number' => __('The number :value cannot be read. Write it like 15000 or 15.000.', ['value' => $value]),
            ]),
        };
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

        if ($unit === '') {
            return;
        }

        /** @var Product $product */
        $product = $this->record;

        $product->priceUnits()->updateOrCreate(
            ['unit' => $unit],
            [
                'selling_price' => self::parseNumber($price) ?? 0,
                'stock' => self::parseNumber($stock) ?? 1,
            ],
        );
    }
}
