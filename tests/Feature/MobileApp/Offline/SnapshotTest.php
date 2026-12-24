<?php

use App\Features\PosV2;
use App\Features\SellingTax;
use App\Models\Tenants\Barcode;
use App\Models\Tenants\Category;
use App\Models\Tenants\PriceUnit;
use App\Models\Tenants\Setting;
use App\Models\Tenants\Table;
use App\Services\MobileApp\Offline\OfflineSnapshot;
use App\Services\MobileApp\Pos\PosCart;
use App\Services\MobileApp\Pos\PosShift;
use Laravel\Pennant\Feature;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

test('the snapshot carries what the offline till sells with', function () {
    offlineLaneActingAs();
    $category = Category::create(['name' => 'Minuman']);
    $product = offlineLaneProduct(['name' => 'Kopi Susu', 'category_id' => $category->id, 'sku' => 'KS-1']);
    $unit = PriceUnit::create(['product_id' => $product->id, 'unit' => 'Box', 'selling_price' => 100000, 'stock' => 6]);
    Barcode::create(['product_id' => $product->id, 'code' => '899100200300', 'type' => 'primary', 'is_active' => true]);
    Barcode::create(['product_id' => $product->id, 'code' => '000000000000', 'type' => 'secondary', 'is_active' => false]);
    $cash = offlineLaneMethod(['name' => 'Cash', 'is_cash' => true]);
    $qris = offlineLaneMethod(['name' => 'QRIS', 'is_qris' => true]);
    $credit = offlineLaneMethod(['name' => 'Credit', 'is_credit' => true]);
    Table::create(['number' => 'A1']);

    $body = getJson(route('app.offline.snapshot'))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('unchanged', false)
        ->assertJsonPath('scope', OfflineSnapshot::scope())
        ->assertJsonPath('shift.open', true)
        ->assertJsonPath('tables.0.number', 'A1')
        ->json();

    $row = collect($body['products'])->firstWhere('id', $product->id);
    expect($row['name'])->toBe('Kopi Susu')
        ->and($row['sku'])->toBe('KS-1')
        ->and($row['category_id'])->toBe($category->id)
        ->and((float) $row['selling_price'])->toBe(20000.0)
        ->and($row['tracks_stock'])->toBeTrue()
        ->and($row['barcodes'])->toContain('899100200300')
        ->and($row['barcodes'])->not->toContain('000000000000')
        ->and($row['price_units'][0])->toMatchArray(['id' => $unit->id, 'unit' => 'Box', 'selling_price' => 100000.0, 'stock' => 6.0])
        ->and(collect($body['categories'])->pluck('name')->all())->toContain('Minuman')
        ->and($body['csrf_token'])->not->toBeEmpty();

    $methods = collect($body['payment_methods'])->keyBy('id');
    expect($methods[$cash->id]['offline'])->toBeTrue()
        ->and($methods[$qris->id]['offline'])->toBeFalse()
        ->and($methods[$credit->id]['offline'])->toBeFalse();
});

test('the snapshot answers unchanged for the current version and changes with the catalog', function () {
    offlineLaneActingAs();
    $product = offlineLaneProduct();

    $version = getJson(route('app.offline.snapshot'))->assertOk()->json('version');

    getJson(route('app.offline.snapshot', ['version' => $version]))
        ->assertOk()
        ->assertJsonPath('unchanged', true)
        ->assertJsonMissingPath('products');

    $this->travel(2)->seconds();
    $product->update(['selling_price' => 25000]);

    getJson(route('app.offline.snapshot', ['version' => $version]))
        ->assertOk()
        ->assertJsonPath('unchanged', false)
        ->assertJsonPath('products.0.selling_price', 25000);
});

test('the snapshot reports the tax, the open shift and the server cart', function () {
    offlineLaneActingAs();
    Feature::activate(SellingTax::class);
    Setting::set('default_tax', 11);
    Setting::set('cash_drawer_enabled', true);
    $product = offlineLaneProduct();

    getJson(route('app.offline.snapshot'))->assertJsonPath('shift.open', false)->assertJsonPath('settings.tax_rate', 11);

    app(PosShift::class)->open(100000);
    app(PosCart::class)->add($product->id, 3);

    $body = getJson(route('app.offline.snapshot'))->assertOk()->json();
    expect($body['shift']['open'])->toBeTrue()
        ->and($body['shift']['id'])->not->toBeNull()
        ->and($body['cart']['lines'][0])->toMatchArray(['product_id' => $product->id, 'qty' => 3.0]);
});

test('the snapshot is forbidden without create selling', function () {
    offlineLaneActingAs(offlineLaneUser([]));

    getJson(route('app.offline.snapshot'))->assertForbidden();
});

test('a cashier with create selling gets the snapshot, not while PosV2 is off', function () {
    offlineLaneActingAs(offlineLaneUser(['create selling']));
    getJson(route('app.offline.snapshot'))->assertOk();

    Feature::deactivate(PosV2::class);
    getJson(route('app.offline.snapshot'))->assertForbidden();
});

test('a guest gets no snapshot', function () {
    getJson(route('app.offline.snapshot'))->assertUnauthorized();
});

test('the POS screens carry the offline config and the server cart', function () {
    offlineLaneActingAs();
    $product = offlineLaneProduct();
    app(PosCart::class)->add($product->id, 1);

    get(route('app.pos'))
        ->assertOk()
        ->assertSee('rel="manifest" href="/app/manifest.webmanifest"', false)
        ->assertSee('window.lakasirOffline', false)
        ->assertSee('data-app-offline-cart', false)
        ->assertSee('data-app-offline-pos', false);

    get(route('app.pos.cart'))->assertOk()->assertSee('data-app-offline-pos', false);
});
