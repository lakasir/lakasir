<?php

use App\Features\Discount;
use App\Features\ProductStock;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\Category;
use App\Models\Tenants\Product;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\RefreshDatabaseWithTenant;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

/** @return array<int, int> ids of the products the catalog shows */
function catalogIds($page): array
{
    return $page->instance()->catalogProducts->pluck('id')->all();
}

test('the catalog lists shown products only, by name', function () {
    posActingAs();
    $hidden = posProduct(['name' => 'Aaa hidden', 'show' => false]);
    $b = posProduct(['name' => 'Bbb tea']);
    $a = posProduct(['name' => 'Aab coffee']);

    $ids = catalogIds(posPage()->assertOk()->assertSee('Bbb tea'));

    expect($ids)->not->toContain($hidden->id)
        ->and(array_search($a->id, $ids))->toBeLessThan(array_search($b->id, $ids));
});

test('a category tab filters the products', function () {
    posActingAs();
    $drinks = Category::factory()->create(['name' => 'Drinks']);
    $tea = posProduct(['name' => 'Tea', 'category_id' => $drinks->id]);
    $bread = posProduct(['name' => 'Bread']);

    $page = posPage()->call('selectCatalogCategory', $drinks->id);
    expect(catalogIds($page))->toBe([$tea->id]);

    $page->call('selectCatalogCategory', 'all');
    expect(catalogIds($page))->toContain($tea->id, $bread->id);
});

test('search matches name, sku and an active barcode', function () {
    posActingAs();
    $tea = posProduct(['name' => 'Jasmine tea', 'sku' => 'SKU-TEA-1']);
    $bread = posProduct(['name' => 'Bread']);
    $bread->barcodes()->create(['code' => '8991234567890', 'type' => 'secondary', 'is_active' => true]);
    $cake = posProduct(['name' => 'Cake']);
    $cake->barcodes()->create(['code' => '8990000000001', 'type' => 'secondary', 'is_active' => false]);

    $page = posPage();
    expect(catalogIds($page->set('catalogSearch', 'jasmine')))->toBe([$tea->id])
        ->and(catalogIds($page->set('catalogSearch', 'SKU-TEA')))->toBe([$tea->id])
        ->and(catalogIds($page->set('catalogSearch', '8991234567890')))->toBe([$bread->id])
        ->and(catalogIds($page->set('catalogSearch', '8990000000001')))->toBe([]);

    $page->set('catalogSearch', 'nothing like this')->assertSee(__('No products match ":query"', ['query' => 'nothing like this']));
});

test('load more shows the next page and stops at the end', function () {
    posActingAs();
    $category = Category::factory()->create();
    Product::factory()->count(25)->create(['category_id' => $category->id, 'stock' => 5]);

    $page = posPage()->call('selectCatalogCategory', $category->id);
    expect(catalogIds($page))->toHaveCount(20)
        ->and($page->instance()->catalogHasMore)->toBeTrue();

    $page->call('loadMoreCatalog');
    expect(catalogIds($page))->toHaveCount(25)
        ->and($page->instance()->catalogHasMore)->toBeFalse();

    $page->call('loadMoreCatalog')->assertSet('catalogLimit', 40);
});

test('an out of stock product cannot be added', function () {
    Feature::activate(ProductStock::class);
    $user = posActingAs();
    $product = posProduct(['name' => 'Empty shelf', 'stock' => 0]);

    posPage()
        ->assertSee(__('Out of stock'))
        ->call('catalogAdd', $product->id)
        ->assertDispatched('pos-toast', type: 'danger')
        ->assertReturned(false);

    expect(CartItem::where('user_id', $user->id)->count())->toBe(0);
});

test('the details sheet adds qty, note and the discount when the feature is on', function () {
    Feature::activate(Discount::class);
    $user = posActingAs();
    $product = posProduct(['name' => 'Latte']);

    posPage()
        ->call('catalogAdd', $product->id, 2, 'less sugar', '1000')
        ->assertDispatched('pos-toast', message: __(':name added', ['name' => 'Latte']), type: 'success');

    $line = CartItem::where('user_id', $user->id)->sole();
    expect((float) $line->qty)->toBe(2.0)
        ->and($line->note)->toBe('less sugar')
        ->and((float) $line->discount_price)->toBe(1000.0);
});

test('the details sheet adds a product in one of its other prices', function () {
    $user = posActingAs();
    $product = posProduct(['name' => 'Kardus']);
    $unit = $product->priceUnits()->create(['unit' => 'dus', 'stock' => 6, 'selling_price' => 110000]);

    posPage()
        ->call('catalogAdd', $product->id, 1, null, null, $unit->id)
        ->assertReturned(true);

    $line = CartItem::where('user_id', $user->id)->sole();
    expect($line->price_unit_id)->toBe($unit->id)
        ->and((float) $line->price)->toBe(110000.0);
});

test('adding the same product in another price unit makes a separate line', function () {
    $user = posActingAs();
    $product = posProduct(['name' => 'Kardus', 'selling_price' => 20000, 'stock' => 20]);
    $unit = $product->priceUnits()->create(['unit' => 'dus', 'stock' => 1, 'selling_price' => 110000]);

    posPage()
        ->call('catalogAdd', $product->id, 1, null, null, $unit->id)
        ->call('catalogAdd', $product->id, 1)
        ->call('catalogAdd', $product->id, 1, null, null, $unit->id);

    $lines = CartItem::where('user_id', $user->id)->orderBy('id')->get();

    expect($lines)->toHaveCount(2)
        ->and($lines[0]->price_unit_id)->toBe($unit->id)
        ->and((float) $lines[0]->qty)->toBe(2.0)
        ->and((float) $lines[0]->price)->toBe(220000.0)
        ->and($lines[1]->price_unit_id)->toBeNull()
        ->and((float) $lines[1]->qty)->toBe(1.0)
        ->and((float) $lines[1]->price)->toBe(20000.0);
});

test('a price unit of another product is refused', function () {
    $user = posActingAs();
    $product = posProduct(['name' => 'Kardus']);
    $other = posProduct(['name' => 'Lain', 'stock' => 5]);
    $unit = $other->priceUnits()->create(['unit' => 'dus', 'stock' => 6, 'selling_price' => 110000]);

    posPage()
        ->call('catalogAdd', $product->id, 1, null, null, $unit->id)
        ->assertDispatched('pos-toast', type: 'danger')
        ->assertReturned(false);

    expect(CartItem::where('user_id', $user->id)->count())->toBe(0);
});

test('scanning a known barcode adds one, scanning again adds another', function () {
    $user = posActingAs();
    $product = posProduct(['name' => 'Soda']);
    $product->barcodes()->create(['code' => '4006381333931', 'type' => 'secondary', 'is_active' => true]);

    $page = posPage()
        ->call('scanBarcode', '4006381333931')
        ->assertDispatched('pos-toast', type: 'success');
    expect((float) CartItem::where('user_id', $user->id)->sole()->qty)->toBe(1.0);

    $page->call('scanBarcode', '4006381333931');
    expect((float) CartItem::where('user_id', $user->id)->sole()->qty)->toBe(2.0);
});

test('scanning an unknown code shows a danger toast', function () {
    $user = posActingAs();

    posPage()
        ->call('scanBarcode', 'NOPE-404')
        ->assertDispatched('pos-toast', type: 'danger');

    expect(CartItem::where('user_id', $user->id)->count())->toBe(0);
});

test('rendering the catalog costs the same queries for 5 or 15 products', function () {
    Feature::activate(ProductStock::class);
    posActingAs();
    $category = Category::factory()->create();

    $count = function () use ($category): int {
        $page = posPage()->set('catalogCategory', $category->id);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $page->call('$refresh');
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    Product::factory()->count(5)->create(['category_id' => $category->id, 'stock' => 3]);
    $five = $count();
    Product::factory()->count(10)->create(['category_id' => $category->id, 'stock' => 3]);
    $fifteen = $count();

    expect($fifteen)->toBe($five);
});
