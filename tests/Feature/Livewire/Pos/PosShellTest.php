<?php

use App\Features\Discount;
use App\Features\SellingTax;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\Setting;
use App\Services\Tenants\SellingService;
use Illuminate\Support\Facades\Cache;
use Laravel\Pennant\Feature;
use Tests\RefreshDatabaseWithTenant;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

test('the POS v2 page renders the shell', function () {
    posActingAs();

    posPage()
        ->assertOk()
        ->assertSee(__('Cashier'));
});

test('adding a product puts one line per product in the cashier cart', function () {
    $user = posActingAs();
    $product = posProduct();

    posPage()
        ->call('addProduct', $product->id)
        ->call('addProduct', $product->id, 2, 'no sugar');

    $line = CartItem::where('user_id', $user->id)->sole();
    expect((float) $line->qty)->toBe(3.0)
        ->and($line->note)->toBe('no sugar');
});

test('adding more than the stock is refused', function () {
    $user = posActingAs();
    $product = posProduct(['stock' => 2]);

    posPage()
        ->call('addProduct', $product->id, 3)
        ->assertDispatched('pos-toast');

    expect(CartItem::where('user_id', $user->id)->count())->toBe(0);
});

test('the page totals are SellingService::calculate() over the cart', function () {
    Setting::set('default_tax', 10);
    Feature::activate(Discount::class);
    Feature::activate(SellingTax::class);
    Cache::clear();
    $user = posActingAs();
    $product = posProduct();

    $page = posPage()
        ->call('addProduct', $product->id, 2)
        ->set('order.discount_price', '5000');
    $line = CartItem::where('user_id', $user->id)->sole();
    $page->call('updateLine', $line->id, 1000, 'less ice');

    $expected = app(SellingService::class)->calculate([
        'products' => [['product_id' => $product->id, 'qty' => 2, 'discount_price' => 1000]],
        'discount_price' => 5000,
        'payment_method_id' => null,
    ]);

    expect($page->instance()->totals['amount_due'])->toBe($expected['amount_due'])
        ->and($page->instance()->totals['tax_price'])->toBe($expected['tax_price']);
});

test('removing the last line resets the order', function () {
    $user = posActingAs();
    $product = posProduct();

    $page = posPage()
        ->call('addProduct', $product->id)
        ->set('order.note', 'table 4');
    $page->call('removeLine', CartItem::where('user_id', $user->id)->sole()->id)
        ->assertSet('order.note', null);
});
