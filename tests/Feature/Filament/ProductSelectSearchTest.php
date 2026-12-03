<?php

use App\Filament\Tenant\Resources\ProductResource;
use App\Filament\Tenant\Resources\ProductResource\Pages\ListProducts;
use App\Filament\Tenant\Resources\PurchasingResource\Traits\HasPurchasingForm;
use App\Filament\Tenant\Resources\StockOpnameResource\Traits\HasStockOpnameItemForm;
use App\Models\Tenants\Product;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    actingAs(User::first());
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
});

function searchableProduct(string $name, string $sku, ?string $barcode = null, bool $isBarcodeActive = true): Product
{
    $product = Product::factory()->create(['name' => $name, 'sku' => $sku]);

    if ($barcode) {
        $product->barcodes()->create([
            'code' => $barcode,
            'type' => 'primary',
            'is_active' => $isBarcodeActive,
        ]);
    }

    return $product;
}

function productSelects(): array
{
    return [
        new class
        {
            use HasPurchasingForm;

            public function schema(): array
            {
                return $this->get();
            }
        },
        new class
        {
            use HasStockOpnameItemForm;

            public function schema(): array
            {
                return $this->get();
            }
        },
    ];
}

test('the product selects keep a live search input', function () {
    foreach (productSelects() as $form) {
        $select = $form->schema()[0];

        expect($select->isSearchable())->toBeTrue()
            ->and($select->getSearchColumns())->not->toBeEmpty()
            ->and($select->hasDynamicSearchResults())->toBeTrue();
    }
});

test('the product selects search by name', function () {
    $product = searchableProduct('Kopi Bubuk', 'SKU-KOPI');

    foreach (productSelects() as $form) {
        expect($form->schema()[0]->getSearchResults('Bubuk'))->toHaveKey($product->id);
    }
});

test('the product selects search by sku', function () {
    $product = searchableProduct('Kopi Bubuk', 'SKU-KOPI');

    foreach (productSelects() as $form) {
        expect($form->schema()[0]->getSearchResults('SKU-KOPI'))->toHaveKey($product->id);
    }
});

test('the product selects search by active barcode', function () {
    $product = searchableProduct('Kopi Bubuk', 'SKU-KOPI', '8991002100011');

    foreach (productSelects() as $form) {
        expect($form->schema()[0]->getSearchResults('8991002100011'))->toHaveKey($product->id);
    }
});

test('the product selects ignore inactive barcodes', function () {
    $product = searchableProduct('Kopi Bubuk', 'SKU-KOPI', '8991002100028', isBarcodeActive: false);

    foreach (productSelects() as $form) {
        expect($form->schema()[0]->getSearchResults('8991002100028'))->toBe([]);
    }
});

test('the product table searches barcodes', function () {
    $product = searchableProduct('Kopi Bubuk', 'SKU-KOPI', '8991002100011');
    searchableProduct('Teh Celup', 'SKU-TEH', '8991002100028');

    Livewire::test(ListProducts::class)
        ->searchTable('8991002100011')
        ->assertCanSeeTableRecords([$product])
        ->assertCanNotSeeTableRecords([Product::where('sku', 'SKU-TEH')->first()]);

    Livewire::test(ListProducts::class)
        ->searchTable('8991002100028')
        ->assertCanSeeTableRecords([Product::where('sku', 'SKU-TEH')->first()])
        ->assertCanNotSeeTableRecords([$product]);
});

test('the product global search matches name and sku', function (string $attribute) {
    $product = searchableProduct('Kopi Bubuk', 'SKU-KOPI');

    $results = ProductResource::getGlobalSearchResults($product->{$attribute});

    expect($results->pluck('title')->all())->toBe([$product->name]);
})->with(['name', 'sku']);
