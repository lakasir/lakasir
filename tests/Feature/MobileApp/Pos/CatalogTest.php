<?php

use App\Features\Discount;
use App\Features\PosV2;
use App\Livewire\App\Pos\Catalog;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\Category;
use App\Models\Tenants\Setting;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

test('the catalog renders products and filters by search and category', function () {
    posLaneActingAs();
    $drinks = Category::create(['name' => 'Drinks']);
    posLaneProduct(['name' => 'Kopi Susu', 'category_id' => $drinks->id]);
    posLaneProduct(['name' => 'Roti Bakar']);

    get(route('app.pos'))->assertOk()->assertSeeLivewire(Catalog::class)->assertSee('Kopi Susu')->assertSee('Roti Bakar');

    Livewire::test(Catalog::class)
        ->set('search', 'Kopi')
        ->assertSee('Kopi Susu')
        ->assertDontSee('Roti Bakar')
        ->set('search', '')
        ->set('category', (string) $drinks->id)
        ->assertSee('Kopi Susu')
        ->assertDontSee('Roti Bakar');
});

test('the catalog is forbidden without create selling', function () {
    posLaneActingAs(posLaneUser([]));

    get(route('app.pos'))->assertForbidden();
});

test('the catalog is forbidden while PosV2 is off', function () {
    posLaneActingAs();
    Feature::deactivate(PosV2::class);

    get(route('app.pos'))->assertForbidden();
});

test('a product is added from the tile and from the product sheet with unit, note and discount', function () {
    posLaneActingAs();
    Feature::activate(Discount::class);
    $product = posLaneProduct(['stock' => 20]);
    $box = $product->priceUnits()->create(['unit' => 'box', 'stock' => 6, 'selling_price' => 100000]);

    $page = Livewire::test(Catalog::class)->call('add', $product->id)->assertDispatched('app-toast');
    expect(CartItem::sole()->qty)->toEqual(1);

    $page->call('showProduct', $product->id)
        ->assertDispatched('app-open-sheet', name: 'product')
        ->set('detail.qty', 2)
        ->set('detail.price_unit_id', (string) $box->id)
        ->set('detail.note', 'no sugar')
        ->set('detail.discount', 5000)
        ->call('addDetail')
        ->assertDispatched('app-close-sheet');

    $line = CartItem::where('price_unit_id', $box->id)->sole();
    expect((float) $line->qty)->toBe(2.0)
        ->and($line->note)->toBe('no sugar')
        ->and((float) $line->discount_price)->toBe(5000.0);
});

test('adding more than the stock is refused', function () {
    posLaneActingAs();
    $product = posLaneProduct(['stock' => 1]);

    Livewire::test(Catalog::class)
        ->call('add', $product->id)
        ->call('add', $product->id)
        ->assertDispatched('app-toast', message: __('Stock is out'), type: 'danger');

    expect((float) CartItem::sole()->qty)->toBe(1.0);
});

test('a barcode scan adds the product, an unknown code is refused', function () {
    posLaneActingAs();
    $product = posLaneProduct(['sku' => 'SKU-777']);

    Livewire::test(Catalog::class)
        ->call('scanBarcode', 'SKU-777')
        ->call('scanBarcode', 'NOPE')
        ->assertDispatched('app-toast', type: 'danger');

    expect(CartItem::sole()->product_id)->toBe($product->id);

    Livewire::test(Catalog::class)->set('search', 'SKU-777')->call('submitSearch')->assertSet('search', '');
    expect((float) CartItem::sole()->qty)->toBe(2.0);
});

test('the catalog sends the cashier to the open-shift gate when the drawer is closed', function () {
    posLaneActingAs();
    Setting::set('cash_drawer_enabled', true);

    Livewire::test(Catalog::class)->assertRedirect(route('app.shift.open'));

    CashDrawer::create(['cash' => 0, 'opened_by' => auth()->id()]);

    Livewire::test(Catalog::class)->assertNoRedirect();
});
