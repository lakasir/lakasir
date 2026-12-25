<?php

use App\Features\PrintProductLabel;
use App\Features\ProductBarcode;
use App\Livewire\App\Products\Form;
use App\Livewire\App\Products\Index;
use App\Livewire\App\Products\PrintLabel;
use App\Livewire\App\Products\Show;
use App\Models\Tenants\Barcode;
use App\Models\Tenants\Category;
use App\Models\Tenants\PriceUnit;
use App\Models\Tenants\Product;
use App\Models\Tenants\SecureInitialPrice;
use App\Models\Tenants\Setting;
use App\Models\Tenants\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

test('the product list renders, searches by name and barcode, and filters', function () {
    actingAs(User::firstOrFail());
    $kopi = catalogLaneProduct(['name' => 'Kopi Susu']);
    $teh = catalogLaneProduct([
        'name' => 'Teh Manis',
        'show' => false,
    ]);
    $teh->barcodes()->create([
        'code' => '899100200',
        'type' => 'secondary',
        'is_active' => true,
    ]);

    get(route('app.products.index'))->assertOk()->assertSee('Kopi Susu')->assertSee('Teh Manis');

    Livewire::test(Index::class)
        ->set('search', '899100200')
        ->assertSee('Teh Manis')
        ->assertDontSee('Kopi Susu')
        ->set('search', '')
        ->set('filters.show', '0')
        ->assertSee('Teh Manis')
        ->assertDontSee('Kopi Susu');
});

test('scanning a known barcode opens the product', function () {
    actingAs(User::firstOrFail());
    $product = catalogLaneProduct();
    $product->barcodes()->create([
        'code' => 'SCAN-1',
        'type' => 'primary',
        'is_active' => true,
    ]);

    Livewire::test(Index::class)
        ->call('handleScan', 'SCAN-1')
        ->assertRedirect(route('app.products.show', ['record' => $product->id]));

    Livewire::test(Index::class)
        ->call('handleScan', 'unknown-code')
        ->assertSet('search', 'unknown-code');
});

test('the product screens are forbidden without read product', function () {
    actingAs(catalogLaneUser());
    $product = catalogLaneProduct();

    get(route('app.products.index'))->assertForbidden();
    get(route('app.products.show', ['record' => $product->id]))->assertForbidden();
});

test('create and edit need their own permission', function () {
    actingAs(catalogLaneUser(['read product']));
    $product = catalogLaneProduct();

    get(route('app.products.index'))->assertOk()->assertDontSee(route('app.products.create'));
    get(route('app.products.create'))->assertForbidden();
    get(route('app.products.edit', ['record' => $product->id]))->assertForbidden();
});

test('a product is created with its barcodes, opening stock and photo', function () {
    Storage::fake('public');
    config(['filesystems.upload_disk' => 'public']);
    actingAs(User::firstOrFail());
    $category = Category::create(['name' => 'Snack']);

    Livewire::test(Form::class)
        ->call('save')
        ->assertHasErrors([
            'form.name',
            'form.category_id',
            'form.unit',
            'form.selling_price',
        ])
        ->set('form.name', 'Keripik')
        ->set('form.category_id', $category->id)
        ->set('form.unit', 'bks')
        ->set('form.stock', 12)
        ->set('form.initial_price', 9000)
        ->set('form.selling_price', 7000)
        ->call('save')
        ->assertHasErrors([
            'form.initial_price',
            'form.selling_price',
        ])
        ->set('form.selling_price', 12000)
        ->call('addBarcode')
        ->set('form.barcodes.0.code', 'KRP-001')
        ->set('photos', [UploadedFile::fake()->image('keripik.jpg')])
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    $product = Product::where('name', 'Keripik')->firstOrFail();

    expect((float) $product->stocks()->sum('stock'))->toBe(12.0)
        ->and($product->sku)->not->toBeEmpty()
        ->and($product->barcodes()->pluck('code')->all())->toBe(['KRP-001'])
        ->and($product->hero_images)->toHaveCount(1);

    Storage::disk('public')->assertExists($product->hero_images[0]);
});

test('a barcode used by another product is rejected', function () {
    actingAs(User::firstOrFail());
    catalogLaneProduct()->barcodes()->create([
        'code' => 'TAKEN',
        'type' => 'primary',
        'is_active' => true,
    ]);

    Livewire::test(Form::class)
        ->set('form.name', 'Lain')
        ->set('form.category_id', Category::firstOrFail()->id)
        ->set('form.unit', 'pcs')
        ->set('form.selling_price', 1000)
        ->call('addBarcode')
        ->set('form.barcodes.0.code', 'TAKEN')
        ->call('save')
        ->assertHasErrors('form.barcodes.0.code');
});

test('a product is updated and its barcodes replaced', function () {
    actingAs(User::firstOrFail());
    $product = catalogLaneProduct();

    Livewire::test(Form::class, ['record' => $product->id])
        ->assertSet('form.name', 'Kopi Susu')
        ->set('form.name', 'Kopi Hitam')
        ->set('form.barcodes', [['id' => null, 'code' => 'NEW-1', 'type' => 'primary', 'description' => '', 'is_active' => true]])
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('app.products.show', ['record' => $product->id]));

    expect($product->fresh()->name)->toBe('Kopi Hitam')
        ->and($product->barcodes()->pluck('code')->all())->toBe(['NEW-1']);
});

test('a category can be created from the product form', function () {
    actingAs(User::firstOrFail());

    Livewire::test(Form::class)
        ->set('newCategoryName', 'Frozen')
        ->call('createCategory')
        ->assertHasNoErrors()
        ->assertSet('form.category_id', Category::where('name', 'Frozen')->value('id'));
});

test('the product detail shows stats and the relation tabs', function () {
    actingAs(User::firstOrFail());
    $product = catalogLaneProduct();
    $product->priceUnits()->create([
        'unit' => 'Dus',
        'selling_price' => 90000,
        'stock' => 12,
    ]);

    get(route('app.products.show', ['record' => $product->id]))
        ->assertOk()
        ->assertSee('Kopi Susu')
        ->assertSee(__('Stock History'));

    Livewire::test(Show::class, ['record' => $product->id])
        ->assertSet('tab', 'stocks')
        ->set('tab', 'price-units')
        ->assertSee('Dus')
        ->set('tab', 'barcodes')
        ->assertSee($product->barcodes()->value('code'));
});

test('product actions toggle status and non stock, add a barcode and manage price units', function () {
    actingAs(User::firstOrFail());
    $product = catalogLaneProduct();

    $component = Livewire::test(Show::class, ['record' => $product->id])
        ->call('toggleShow')
        ->assertDispatched('app-toast');
    expect((bool) $product->fresh()->show)->toBeFalse();

    $component->call('toggleNonStock');
    expect((bool) $product->fresh()->is_non_stock)->toBeTrue()
        ->and((float) $product->fresh()->stock)->toBe(0.0);

    $component->call('openBarcodeSheet')
        ->set('barcodeForm.code', 'ADD-777')
        ->call('saveBarcode')
        ->assertHasNoErrors();
    expect(Barcode::where('code', 'ADD-777')->where('product_id', $product->id)->exists())->toBeTrue();

    $component->call('openPriceUnitSheet')
        ->set('priceUnitForm.unit', 'Pak')
        ->set('priceUnitForm.selling_price', 45000)
        ->set('priceUnitForm.stock', 6)
        ->call('savePriceUnit')
        ->assertHasNoErrors();
    $priceUnit = PriceUnit::where('product_id', $product->id)->firstOrFail();

    $component->call('deletePriceUnit', $priceUnit->id);
    expect(PriceUnit::find($priceUnit->id))->toBeNull();
});

test('a stock entry is added through the stock service', function () {
    actingAs(User::firstOrFail());
    $product = catalogLaneProduct();

    Livewire::test(Show::class, ['record' => $product->id])
        ->call('openStockSheet')
        ->set('stockForm.stock', 5)
        ->set('stockForm.initial_price', 6000)
        ->set('stockForm.selling_price', 9000)
        ->call('saveStock')
        ->assertHasNoErrors();

    expect($product->stocks()->count())->toBe(2)
        ->and((float) $product->stocks()->sum('stock'))->toBe(15.0);
});

test('stock entries need the product stock permissions', function () {
    actingAs(catalogLaneUser([
        'read product',
        'update product',
    ]));
    $product = catalogLaneProduct();

    Livewire::test(Show::class, ['record' => $product->id])
        ->call('openStockSheet')
        ->assertForbidden();
});

test('a product is soft deleted, restored and force deleted', function () {
    actingAs(User::firstOrFail());
    $product = catalogLaneProduct();

    Livewire::test(Show::class, ['record' => $product->id])
        ->call('confirmDelete', $product->id, $product->name)
        ->assertDispatched('app-confirm')
        ->call('deleteRecord', $product->id)
        ->assertRedirect(route('app.products.index'));
    expect(Product::find($product->id))->toBeNull()
        ->and(Product::withTrashed()->find($product->id))->not->toBeNull();

    Livewire::test(Show::class, ['record' => $product->id])->call('restore');
    expect(Product::find($product->id))->not->toBeNull();

    $product->delete();
    Livewire::test(Show::class, ['record' => $product->id])->call('forceDeleteRecord');
    expect(Product::withTrashed()->find($product->id))->toBeNull();
});

test('products are bulk deleted', function () {
    actingAs(User::firstOrFail());
    $a = catalogLaneProduct(['name' => 'A']);
    $b = catalogLaneProduct(['name' => 'B']);

    Livewire::test(Index::class)
        ->call('toggleSelecting')
        ->call('toggleSelected', $a->id)
        ->call('toggleSelected', $b->id)
        ->call('confirmDeleteSelected')
        ->assertDispatched('app-confirm')
        ->call('deleteSelected')
        ->assertDispatched('app-toast');

    expect(Product::whereKey([
        $a->id,
        $b->id,
    ])->count())->toBe(0);
});

test('the initial price stays hidden until the secure password is given', function () {
    actingAs($user = User::firstOrFail());
    Setting::set('secure_initial_price_enabled', true);
    SecureInitialPrice::create([
        'user_id' => $user->id,
        'password' => bcrypt('rahasia'),
    ]);
    $product = catalogLaneProduct(['initial_price' => 4321]);

    Livewire::test(Show::class, ['record' => $product->id])
        ->assertDontSee('4.321')
        ->assertDontSee('4,321')
        ->set('initialPricePassword', 'salah')
        ->call('unlockInitialPrice')
        ->assertHasErrors('initialPricePassword')
        ->set('initialPricePassword', 'rahasia')
        ->call('unlockInitialPrice')
        ->assertHasNoErrors();

    Livewire::test(Form::class, ['record' => $product->id])
        ->assertSet('form.initial_price', 4321.0);
});

test('the locked initial price is not sent to the edit form', function () {
    actingAs(User::firstOrFail());
    Setting::set('secure_initial_price_enabled', true);
    $product = catalogLaneProduct(['initial_price' => 4321]);

    Livewire::test(Form::class, ['record' => $product->id])
        ->assertSet('form.initial_price', null)
        ->set('form.selling_price', 9999)
        ->call('save')
        ->assertHasNoErrors();

    expect((float) $product->fresh()->initial_price)->toBe(4321.0)
        ->and((float) $product->fresh()->selling_price)->toBe(9999.0);
});

test('the barcode tab and add barcode follow the product barcode flag', function () {
    actingAs(User::firstOrFail());
    Feature::deactivate(ProductBarcode::class);
    $product = catalogLaneProduct();

    Livewire::test(Show::class, ['record' => $product->id])
        ->assertDontSee(__('Barcodes').'</button>', false)
        ->call('openBarcodeSheet')
        ->assertForbidden();
});

test('labels are generated for printing', function () {
    actingAs(User::firstOrFail());
    $product = catalogLaneProduct();
    $code = $product->barcodes()->value('code');

    get(route('app.products.label', ['record' => $product->id]))->assertOk();

    Livewire::test(PrintLabel::class, ['record' => $product->id])
        ->assertSet('data.barcode', $code)
        ->set('data.qty', 3)
        ->call('applySetting')
        ->assertHasNoErrors()
        ->assertCount('labels', 3)
        ->assertSee('<svg', false);
});

test('print label needs the print label permission', function () {
    $product = catalogLaneProduct();
    actingAs(catalogLaneUser(['read product']));

    get(route('app.products.label', ['record' => $product->id]))->assertForbidden();
});

test('print label is forbidden while its flag is off', function () {
    $product = catalogLaneProduct();
    actingAs(User::firstOrFail());
    Feature::deactivate(PrintProductLabel::class);

    get(route('app.products.label', ['record' => $product->id]))->assertForbidden();
});
