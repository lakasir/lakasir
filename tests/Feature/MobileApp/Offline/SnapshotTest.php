<?php

use App\Enums\SalesChannel;
use App\Features\PosV2;
use App\Features\SellingTax;
use App\Features\Voucher;
use App\Models\Tenants\Barcode;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\Category;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\PriceUnit;
use App\Models\Tenants\Setting;
use App\Models\Tenants\Table;
use App\Services\MobileApp\Offline\OfflineConfig;
use App\Services\MobileApp\Offline\OfflineSnapshot;
use App\Services\MobileApp\Pos\PosCart;
use App\Services\MobileApp\Pos\PosShift;
use App\Services\Tenants\ChannelFeeSettings;
use Laravel\Pennant\Feature;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

test('the snapshot carries what the offline till sells with', function () {
    offlineLaneActingAs();
    $category = Category::create(['name' => 'Minuman']);
    $product = offlineLaneProduct([
        'name' => 'Kopi Susu',
        'category_id' => $category->id,
        'sku' => 'KS-1',
    ]);
    $unit = PriceUnit::create([
        'product_id' => $product->id,
        'unit' => 'Box',
        'selling_price' => 100000,
        'stock' => 6,
    ]);
    Barcode::create([
        'product_id' => $product->id,
        'code' => '899100200300',
        'type' => 'primary',
        'is_active' => true,
    ]);
    Barcode::create([
        'product_id' => $product->id,
        'code' => '000000000000',
        'type' => 'secondary',
        'is_active' => false,
    ]);
    $cash = offlineLaneMethod([
        'name' => 'Cash',
        'is_cash' => true,
    ]);
    $qris = offlineLaneMethod([
        'name' => 'QRIS',
        'is_qris' => true,
    ]);
    $credit = offlineLaneMethod([
        'name' => 'Credit',
        'is_credit' => true,
    ]);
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
        ->and($row['price_units'][0])->toMatchArray([
            'id' => $unit->id,
            'unit' => 'Box',
            'selling_price' => 100000.0,
            'stock' => 6.0,
        ])
        ->and(collect($body['categories'])->pluck('name')->all())->toContain('Minuman')
        ->and($body['csrf_token'])->not->toBeEmpty();

    $methods = collect($body['payment_methods'])->keyBy('id');
    expect($methods[$cash->id]['offline'])->toBeTrue()
        ->and($methods[$qris->id]['offline'])->toBeTrue()
        ->and($methods[$qris->id]['type'])->toBe('qr')
        ->and($methods[$credit->id]['offline'])->toBeFalse();
});

test('the snapshot carries every sales channel with its own methods and platform fee', function () {
    offlineLaneActingAs();
    $cash = offlineLaneMethod([
        'name' => 'Cash',
        'is_cash' => true,
    ]);
    $qris = offlineLaneMethod([
        'name' => 'QRIS',
        'is_qris' => true,
    ]);
    $credit = offlineLaneMethod([
        'name' => 'Credit',
        'is_credit' => true,
    ]);
    $gofood = PaymentMethod::forChannel(SalesChannel::GoFood);
    $shopee = PaymentMethod::forChannel(SalesChannel::ShopeeFood);
    Setting::set(ChannelFeeSettings::percentKey(SalesChannel::GoFood), 20);
    Setting::set(ChannelFeeSettings::fixedKey(SalesChannel::GoFood), 1000);
    Setting::set(ChannelFeeSettings::percentKey(SalesChannel::GrabFood), 25.5);
    Setting::set(ChannelFeeSettings::PPN_KEY, 11);

    $body = getJson(route('app.offline.snapshot'))->assertOk()->json();
    $channels = collect($body['channels'])->keyBy('value');

    expect($channels->keys()->all())->toBe(array_column(SalesChannel::cases(), 'value'))
        ->and($channels['direct']['delivery'])->toBeFalse()
        ->and($channels['direct']['fee'])->toEqual([
            'percent' => 0.0,
            'fixed' => 0.0,
            'ppn' => 0.0,
        ])
        ->and(collect($channels['direct']['methods'])->pluck('id')->all())->toBe(collect($body['payment_methods'])->pluck('id')->all())
        ->and($channels['gofood']['delivery'])->toBeTrue()
        ->and($channels['gofood']['fee'])->toEqual([
            'percent' => 20.0,
            'fixed' => 1000.0,
            'ppn' => 11.0,
        ])
        ->and($channels['grabfood']['fee'])->toEqual([
            'percent' => 25.5,
            'fixed' => 0.0,
            'ppn' => 11.0,
        ])
        ->and($channels['tiktokshop']['fee'])->toEqual([
            'percent' => 0.0,
            'fixed' => 0.0,
            'ppn' => 11.0,
        ]);

    $gofoodMethods = collect($channels['gofood']['methods'])->keyBy('id');
    expect($gofoodMethods->keys()->all())->toContain($gofood->id, $qris->id, $credit->id)
        ->not->toContain($cash->id, $shopee->id)
        ->and($gofoodMethods[$gofood->id]['offline'])->toBeTrue()
        ->and($gofoodMethods[$gofood->id]['channel'])->toBe('gofood')
        ->and($gofoodMethods[$qris->id]['offline'])->toBeTrue()
        ->and($gofoodMethods[$credit->id]['offline'])->toBeFalse()
        ->and(collect($channels['grabfood']['methods'])->pluck('id')->all())->not->toContain($gofood->id, $shopee->id, $cash->id);
});

test('a changed channel fee changes the snapshot version', function () {
    offlineLaneActingAs();
    offlineLaneProduct();

    $version = getJson(route('app.offline.snapshot'))->assertOk()->json('version');
    Setting::set(ChannelFeeSettings::percentKey(SalesChannel::ShopeeFood), 18);

    getJson(route('app.offline.snapshot', ['version' => $version]))
        ->assertOk()
        ->assertJsonPath('unchanged', false)
        ->assertJsonPath('channels.2.fee.percent', 18);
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
    offlineLaneCartItem($product, 3);

    $body = getJson(route('app.offline.snapshot'))->assertOk()->json();
    expect($body['shift']['open'])->toBeTrue()
        ->and($body['shift']['id'])->not->toBeNull()
        ->and($body['cart']['lines'][0])->toMatchArray([
            'product_id' => $product->id,
            'qty' => 3.0,
        ]);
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

test('the POS screens carry the offline config with the checkout and migration endpoints', function () {
    offlineLaneActingAs();

    get(route('app.pos'))
        ->assertOk()
        ->assertSee('rel="manifest" href="/app/manifest.webmanifest"', false)
        ->assertSee('window.lakasirOffline', false)
        ->assertSee('data-app-pos', false)
        ->assertDontSee('data-app-offline-pos', false);

    $config = app(OfflineConfig::class)->toArray();
    expect($config['urls']['checkout'])->toBe('/app/pos/checkout')
        ->and($config['urls']['cartForget'])->toBe('/app/offline/cart/forget')
        ->and($config['t']['channel.gofood'])->toBe(SalesChannel::GoFood->label());
});

test('the server cart moved into the local cart is deleted once and the order resets', function () {
    offlineLaneActingAs();
    $product = offlineLaneProduct();
    $other = offlineLaneProduct();
    $first = offlineLaneCartItem($product, 2);
    $second = offlineLaneCartItem($other, 1);
    session()->put(PosCart::sessionKey(), ['note' => 'keep']);

    $lines = getJson(route('app.offline.snapshot'))->json('cart.lines');
    expect(collect($lines)->pluck('id')->all())->toBe([
        $first->id,
        $second->id,
    ]);

    postJson(route('app.offline.cart.forget'), ['ids' => [$first->id]])->assertOk();
    expect(CartItem::pluck('id')->all())->toBe([$second->id])
        ->and(app(PosCart::class)->order()['note'])->toBe('keep');

    postJson(route('app.offline.cart.forget'), ['ids' => [$second->id]])->assertOk();
    expect(CartItem::count())->toBe(0)
        ->and(app(PosCart::class)->order()['note'])->toBeNull();
});

test('the snapshot carries what the browser prices vouchers and methods with', function () {
    offlineLaneActingAs();
    Feature::activate(Voucher::class);
    App\Models\Tenants\Voucher::create([
        'name' => 'Promo',
        'code' => 'HEMAT',
        'type' => 'percentage',
        'nominal' => 10,
        'kuota' => 5,
        'start_date' => today()->subDay(),
        'expired' => today()->addDay(),
        'minimal_buying' => 1000,
    ]);
    offlineLaneMethod([
        'name' => 'QRIS',
        'is_qris' => true,
    ]);

    $body = getJson(route('app.offline.snapshot'))->assertOk()->json();

    expect($body['vouchers'][0])->toMatchArray([
        'code' => 'HEMAT',
        'name' => 'Promo',
        'type' => 'percentage',
        'nominal' => 10.0,
    ])
        ->and($body['payment_methods'][0])->toHaveKeys([
            'qris_image_url',
            'channel',
            'offline',
        ]);
});
