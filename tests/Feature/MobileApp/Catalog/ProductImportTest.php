<?php

use App\Livewire\App\Products\Import;
use App\Models\Tenants\Product;
use App\Models\Tenants\User;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

test('the import screen needs the import product permission', function () {
    actingAs(catalogLaneUser(['read product']));

    get(route('app.products.import'))->assertForbidden();
});

test('the import screen renders for the owner', function () {
    actingAs(User::firstOrFail());

    get(route('app.products.import'))->assertOk()->assertSee(__('Download example CSV'));
});

test('a csv is mapped from its headers and imported', function () {
    actingAs(User::firstOrFail());
    $csv = "name,category,sku,unit,stock,initial_price,selling_price\nMie Goreng,Makanan,MIE-1,pcs,20,2500,3500\n";

    Livewire::test(Import::class)
        ->set('file', UploadedFile::fake()->createWithContent('products.csv', $csv))
        ->assertSet('columnMap.name', 'name')
        ->assertSet('columnMap.category', 'category')
        ->assertSet('columnMap.barcode', null)
        ->call('import')
        ->assertHasNoErrors()
        ->assertRedirect(route('app.products.index'));

    $product = Product::where('sku', 'MIE-1')->firstOrFail();

    expect($product->name)->toBe('Mie Goreng')
        ->and($product->category->name)->toBe('Makanan')
        ->and((float) $product->selling_price)->toBe(3500.0);
});

test('required columns must be mapped', function () {
    actingAs(User::firstOrFail());

    Livewire::test(Import::class)
        ->set('file', UploadedFile::fake()->createWithContent('products.csv', "title,price\nX,1\n"))
        ->call('import')
        ->assertHasErrors([
            'columnMap.name',
            'columnMap.category',
        ]);
});
