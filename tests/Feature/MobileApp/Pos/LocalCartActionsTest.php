<?php

use App\Features\Voucher as VoucherFeature;
use App\Livewire\App\Pos\Cart;
use App\Models\Tenants\Voucher;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

function posLaneLocalInput(int $productId, int $qty = 2, array $order = []): array
{
    return array_merge([
        'products' => [['product_id' => $productId, 'qty' => $qty, 'discount_price' => 0]],
        'member_id' => null,
        'table_id' => null,
        'discount_price' => 0,
        'voucher' => null,
        'note' => null,
        'friend_price' => false,
        'channel' => 'direct',
        'payment_method_id' => null,
    ], $order);
}

test('a voucher is checked against the local cart: refused with its reason, or its definition returned', function () {
    posLaneActingAs();
    Feature::activate(VoucherFeature::class);
    $product = posLaneProduct();
    Voucher::create([
        'name' => 'Promo',
        'code' => 'HEMAT',
        'type' => 'percentage',
        'nominal' => 10,
        'kuota' => 5,
        'start_date' => today()->subDay(),
        'expired' => today()->addDay(),
        'minimal_buying' => 30000,
    ]);

    $page = Livewire::test(Cart::class);

    expect($page->instance()->checkVoucher('NOPE', posLaneLocalInput($product->id)))->toHaveKey('error')
        ->and($page->instance()->checkVoucher('HEMAT', posLaneLocalInput($product->id, 1)))->toHaveKey('error')
        ->and($page->instance()->checkVoucher('HEMAT', posLaneLocalInput($product->id))['voucher'])
        ->toMatchArray([
            'code' => 'HEMAT',
            'type' => 'percentage',
            'nominal' => 10.0,
            'minimal_buying' => 30000.0,
        ]);
});

test('a friend price needs the permission, a reason and stays between the cost and the normal total', function () {
    posLaneActingAs();
    $product = posLaneProduct();
    $page = Livewire::test(Cart::class);
    $input = posLaneLocalInput($product->id);

    expect($page->instance()->checkCustomTotal(30000, '', $input)['errors'])->toHaveKey('friend_reason')
        ->and($page->instance()->checkCustomTotal(50000, 'teman', $input)['errors'])->toHaveKey('custom_total')
        ->and($page->instance()->checkCustomTotal(15000, 'teman', $input)['errors'])->toHaveKey('custom_total')
        ->and($page->instance()->checkCustomTotal('30000', 'teman', $input))->toMatchArray([
            'errors' => [],
            'friend' => ['total' => 30000.0, 'reason' => 'teman'],
        ]);
});

test('a cashier without use friend price is refused', function () {
    posLaneActingAs(posLaneUser(['create selling']));
    $product = posLaneProduct();

    $result = Livewire::test(Cart::class)->instance()->checkCustomTotal(30000, 'teman', posLaneLocalInput($product->id));

    expect($result['errors'])->toHaveKey('custom_total')->and($result)->not->toHaveKey('friend');
});
