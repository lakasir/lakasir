<?php

use App\Filament\Tenant\Resources\ProductResource\Pages\ViewProduct;
use App\Filament\Tenant\Resources\ProductResource\RelationManagers\BarcodesRelationManager;
use App\Models\Tenants\Barcode;
use App\Models\Tenants\Category;
use App\Models\Tenants\Product;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

function productForBarcodes(): Product
{
    actingAs(User::first());
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    return Product::factory()->create([
        'category_id' => Category::factory()->create()->id,
        'name' => 'Produk Barcode',
    ]);
}

test('the product view offers the barcode tab', function () {
    $product = productForBarcodes();

    $tabs = collect(
        Livewire::test(ViewProduct::class, ['record' => $product->getRouteKey()])
            ->instance()
            ->getRelationManagers()
    )->map(fn ($manager) => $manager->relationManager);

    expect($tabs)->toContain(BarcodesRelationManager::class);
});

test('the barcode table lists the product barcodes and adds one', function () {
    $product = productForBarcodes();
    $product->barcodes()->create(['code' => '8991002100011', 'type' => 'secondary']);

    Livewire::test(BarcodesRelationManager::class, [
        'ownerRecord' => $product,
        'pageClass' => ViewProduct::class,
    ])
        ->assertCanSeeTableRecords($product->barcodes)
        ->callTableAction('create', data: [
            'code' => '8991002100028',
            'type' => 'internal',
            'is_active' => true,
        ])
        ->assertHasNoTableActionErrors();

    expect(Barcode::where('code', '8991002100028')->value('product_id'))->toBe($product->id);
});

test('the header shortcut adds a barcode with the company of the product', function () {
    $product = productForBarcodes();

    Livewire::test(ViewProduct::class, ['record' => $product->getRouteKey()])
        ->assertActionExists('addBarcode')
        ->call('addBarcode', [
            'code' => '8991002100035',
            'type' => 'primary',
            'is_active' => true,
        ]);

    $barcode = Barcode::where('code', '8991002100035')->first();

    expect($barcode)->not->toBeNull()
        ->and($barcode->product_id)->toBe($product->id)
        ->and($barcode->company_id)->toBe($product->company_id);
});

test('the header shortcut form validates its own barcode code', function () {
    $product = productForBarcodes();
    $product->barcodes()->create(['code' => '8991002100059', 'type' => 'primary']);

    Livewire::test(ViewProduct::class, ['record' => $product->getRouteKey()])
        ->mountAction('addBarcode')
        ->setActionData([
            'code' => '8991002100059',
            'type' => 'primary',
            'is_active' => true,
        ])
        ->callMountedAction();

    expect(Barcode::where('code', '8991002100059')->count())->toBe(1);
});

test('the barcode table refuses a code already taken in the company', function () {
    $product = productForBarcodes();
    $product->barcodes()->create(['code' => '8991002100042', 'type' => 'primary']);

    Livewire::test(BarcodesRelationManager::class, [
        'ownerRecord' => $product,
        'pageClass' => ViewProduct::class,
    ])
        ->callTableAction('create', data: [
            'code' => '8991002100042',
            'type' => 'primary',
            'is_active' => true,
        ])
        ->assertHasTableActionErrors(['code']);

    expect(Barcode::where('code', '8991002100042')->count())->toBe(1);
});
