<?php

use App\Filament\Imports\ProductImporter;
use App\Models\Company;
use App\Models\Tenants\Product;
use App\Models\Tenants\User;
use Filament\Actions\Imports\Models\FailedImportRow;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Validation\ValidationException;
use Tests\RefreshDatabaseWithTenant;

uses(RefreshDatabaseWithTenant::class);

function runImport(array $rows, ?array $columnMap = null, ?int $userId = null): Import
{
    $columnMap ??= [
        'name' => 'name',
        'category' => 'category',
        'sku' => 'sku',
        'barcode' => 'barcode',
        'unit' => 'unit',
        'stock' => 'stock',
        'initial_price' => 'initial_price',
        'selling_price' => 'selling_price',
        'type' => 'type',
        'other_price' => 'other_price',
    ];

    $import = Import::create([
        'file_name' => 'products.csv',
        'file_path' => 'products.csv',
        'importer' => ProductImporter::class,
        'user_id' => $userId ?? User::query()->firstOrFail()->getKey(),
        'total_rows' => count($rows),
        'successful_rows' => 0,
        'processed_rows' => 0,
    ]);

    foreach ($rows as $row) {
        try {
            (new ProductImporter($import, $columnMap, []))($row);
            $import->increment('successful_rows');
        } catch (ValidationException $e) {
            FailedImportRow::create([
                'import_id' => $import->getKey(),
                'data' => $row,
                'validation_error' => $e->getMessage(),
            ]);
        }

        $import->increment('processed_rows');
    }

    return $import->refresh();
}

function productRow(array $overrides = []): array
{
    return array_merge([
        'name' => 'Kopi Sachet',
        'category' => 'Minuman',
        'sku' => 'KOPI-1',
        'barcode' => null,
        'unit' => 'pcs',
        'stock' => 10,
        'initial_price' => 2000,
        'selling_price' => 3000,
        'type' => 'product',
        'other_price' => null,
    ], $overrides);
}

test('a csv row creates a product with a category and a stock row', function () {
    runImport([productRow()]);

    $product = Product::where('sku', 'KOPI-1')->firstOrFail();

    expect($product->name)->toBe('Kopi Sachet')
        ->and($product->category->name)->toBe('Minuman')
        ->and((int) $product->stock)->toBe(10)
        ->and((float) $product->selling_price)->toBe(3000.0);

    expect($product->stocks()->count())->toBeGreaterThan(0);
});

test('re-importing the same sku updates instead of duplicating', function () {
    runImport([productRow()]);
    runImport([productRow(['selling_price' => 4500])]);

    expect(Product::where('sku', 'KOPI-1')->count())->toBe(1);
    expect((float) Product::where('sku', 'KOPI-1')->value('selling_price'))->toBe(4500.0);
});

test('a product without sku is matched on name and category', function () {
    runImport([productRow(['sku' => null])]);
    runImport([productRow(['sku' => null, 'initial_price' => 2500])]);

    expect(Product::where('name', 'Kopi Sachet')->count())->toBe(1);
    expect((float) Product::where('name', 'Kopi Sachet')->value('initial_price'))->toBe(2500.0);
});

test('the same name in another category stays a separate product', function () {
    runImport([productRow(['sku' => null])]);
    runImport([productRow(['sku' => null, 'category' => 'Snack'])]);

    expect(Product::where('name', 'Kopi Sachet')->count())->toBe(2);
});

test('an imported barcode replaces the fallback one', function () {
    runImport([productRow(['barcode' => '8991234567890'])]);

    $product = Product::where('sku', 'KOPI-1')->firstOrFail();

    expect($product->barcodes()->count())->toBe(1)
        ->and($product->barcodes()->first()->code)->toBe('8991234567890');
});

test('other_price creates a price unit and a short cell is ignored', function () {
    runImport([productRow(['other_price' => '25000,dus,12'])]);
    runImport([productRow(['sku' => 'KOPI-2', 'name' => 'Teh', 'other_price' => '25000'])]);

    $product = Product::where('sku', 'KOPI-1')->firstOrFail();

    expect($product->priceUnits()->count())->toBe(1)
        ->and($product->priceUnits()->first()->unit)->toBe('dus');

    expect(Product::where('sku', 'KOPI-2')->firstOrFail()->priceUnits()->count())->toBe(0);
});

test('a row without a name is skipped instead of creating an empty product', function () {
    $import = runImport([productRow(['name' => '', 'sku' => 'KOSONG'])]);

    expect(Product::where('sku', 'KOSONG')->count())->toBe(0);
});

test('imported products belong to the company of the importing user, not company zero', function () {
    $user = User::query()->firstOrFail();
    $companyId = (int) $user->companies()->value('companies.id');

    runImport([productRow()], userId: $user->getKey());

    $product = Product::withoutGlobalScopes()->where('sku', 'KOPI-1')->firstOrFail();

    expect((int) $product->company_id)->toBe($companyId)
        ->and((int) $product->company_id)->not->toBe(0);
});

test('the import refuses to run when the user has no company', function () {
    $user = User::query()->firstOrFail();
    $user->forceFill(['default_company_id' => null])->save();
    $user->companies()->detach();

    runImport([productRow()], userId: $user->getKey());
})->throws(RuntimeException::class);

test('the company active when the import started wins over the user default company', function () {
    $user = User::query()->firstOrFail();
    $defaultCompany = (int) $user->companies()->where('enabled', true)->orderBy('companies.id')->value('companies.id');

    $other = Company::query()->whereKey($defaultCompany)->firstOrFail()->replicate();
    $other->name = 'Second Shop';
    $other->save();
    $user->companies()->attach($other->getKey(), ['is_owner' => true]);

    $user->forceFill(['default_company_id' => $defaultCompany])->save();

    $import = Import::create([
        'file_name' => 'products.csv',
        'file_path' => 'products.csv',
        'importer' => ProductImporter::class,
        'user_id' => $user->getKey(),
        'total_rows' => 1,
        'successful_rows' => 0,
        'processed_rows' => 0,
    ]);

    (new ProductImporter($import, [
        'name' => 'name',
        'category' => 'category',
        'sku' => 'sku',
        'stock' => 'stock',
        'initial_price' => 'initial_price',
        'selling_price' => 'selling_price',
    ], ['company_id' => $other->getKey()]))(productRow());

    $product = Product::withoutGlobalScopes()->where('sku', 'KOPI-1')->firstOrFail();

    expect((int) $product->company_id)->toBe((int) $other->getKey())
        ->and((int) $product->company_id)->not->toBe($defaultCompany);
});

test('a row without a unit falls back to PCS instead of failing the not-null column', function () {
    $row = productRow();
    unset($row['unit']);

    runImport([$row]);

    $product = Product::withoutGlobalScopes()->where('sku', 'KOPI-1')->firstOrFail();

    expect($product->unit)->toBe('PCS');
});

test('re-importing leaves the stock of an existing product alone', function () {
    runImport([productRow(['stock' => 10])]);
    runImport([productRow(['stock' => 99, 'selling_price' => 4500])]);

    $product = Product::where('sku', 'KOPI-1')->firstOrFail();

    expect((int) $product->stock)->toBe(10)
        ->and((float) $product->selling_price)->toBe(4500.0);
});

test('an imported barcode keeps the secondary codes the product already has', function () {
    runImport([productRow(['barcode' => '8991234567890'])]);

    $product = Product::where('sku', 'KOPI-1')->firstOrFail();
    $product->barcodes()->create(['code' => 'SECONDARY-1', 'type' => 'secondary', 'is_active' => true]);

    runImport([productRow(['barcode' => '8991234567890', 'selling_price' => 4500])]);

    $codes = $product->barcodes()->pluck('code')->all();

    expect($codes)->toHaveCount(2)
        ->and($codes)->toContain('8991234567890')
        ->and($codes)->toContain('SECONDARY-1');
});

test('re-importing the same unit updates the price unit instead of duplicating it', function () {
    runImport([productRow(['other_price' => '25000,dus,12'])]);
    runImport([productRow(['other_price' => '30000,dus,12'])]);

    $product = Product::where('sku', 'KOPI-1')->firstOrFail();

    expect($product->priceUnits()->count())->toBe(1)
        ->and((float) $product->priceUnits()->first()->selling_price)->toBe(30000.0);
});

test('columns that are not mapped or empty keep the values of the product', function (array $row, array $columnMap) {
    runImport([productRow(['unit' => 'dus'])]);

    runImport([$row], $columnMap);

    $product = Product::where('sku', 'KOPI-1')->sole();

    expect((float) $product->selling_price)->toBe(4500.0)
        ->and((float) $product->initial_price)->toBe(2000.0)
        ->and($product->unit)->toBe('dus')
        ->and($product->type)->toBe('product');
})->with([
    'matched by sku' => [
        [
            'name' => 'Kopi Sachet',
            'category' => 'Minuman',
            'sku' => 'KOPI-1',
            'selling_price' => 4500,
        ],
        [
            'name' => 'name',
            'category' => 'category',
            'sku' => 'sku',
            'selling_price' => 'selling_price',
        ],
    ],
    'matched by name' => [
        [
            'name' => 'Kopi Sachet',
            'category' => 'Minuman',
            'selling_price' => 4500,
        ],
        [
            'name' => 'name',
            'category' => 'category',
            'selling_price' => 'selling_price',
        ],
    ],
    'empty cells' => [
        [
            'name' => 'Kopi Sachet',
            'category' => 'Minuman',
            'sku' => 'KOPI-1',
            'unit' => '',
            'initial_price' => '',
            'selling_price' => 4500,
        ],
        [
            'name' => 'name',
            'category' => 'category',
            'sku' => 'sku',
            'unit' => 'unit',
            'initial_price' => 'initial_price',
            'selling_price' => 'selling_price',
        ],
    ],
]);

test('prices and stock are read with Indonesian and English separators', function (string $written, float $expected) {
    runImport([productRow([
        'initial_price' => '0',
        'selling_price' => $written,
    ])]);

    expect((float) Product::where('sku', 'KOPI-1')->sole()->selling_price)->toBe($expected);
})->with([
    ['15000', 15000],
    ['15.000', 15000],
    ['Rp 1.500.000', 1500000],
    ['1.500.000,50', 1500000.5],
    ['15,000', 15000],
    ['1,500,000.50', 1500000.5],
    ['1500.5', 1500.5],
    ['1500,50', 1500.5],
]);

test('a stock with a thousands separator is not divided by a thousand', function () {
    runImport([productRow([
        'stock' => '1.500',
        'other_price' => '25.000,dus,12',
    ])]);

    $product = Product::where('sku', 'KOPI-1')->sole();

    expect((float) $product->stock)->toBe(1500.0)
        ->and((float) $product->priceUnits()->sole()->selling_price)->toBe(25000.0);
});

test('a number that cannot be read refuses the row', function (array $cells) {
    $import = runImport([productRow($cells)]);

    expect($import->getFailedRowsCount())->toBe(1)
        ->and(Product::where('sku', 'KOPI-1')->count())->toBe(0);
})->with([
    [['selling_price' => '15.0000']],
    [['selling_price' => '1.50.000']],
    [['selling_price' => 'mahal']],
    [['selling_price' => '-5000']],
    [['stock' => '2,5']],
]);
