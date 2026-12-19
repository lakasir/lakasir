<?php

use App\Enums\SalesChannel;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Selling;
use Tests\RefreshDatabaseWithTenant;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

function posChannelMethod(): PaymentMethod
{
    return PaymentMethod::create([
        'name' => 'Cash POS',
        'is_cash' => true,
        'is_debit' => false,
        'is_credit' => false,
        'is_wallet' => false,
        'is_qris' => false,
    ]);
}

test('the POS stores the channel and the fee of a delivery order', function () {
    $user = posActingAs();
    $product = posProduct();
    $method = posChannelMethod();

    $page = posPage()->call('addProduct', $product->id, 1)
        ->call('selectChannel', SalesChannel::GrabFood->value)
        ->call('applyFeePercent', 10);

    expect($page->get('order.fee_percent'))->toBe(10.0)
        ->and($page->get('totals.fee'))->toBe(2000.0);

    $page->call('startPayment')
        ->call('pay', $method->id, 20000, null, 20000)
        ->assertSet('paymentStep', 'success');

    $selling = Selling::sole();
    expect($selling->channel)->toBe(SalesChannel::GrabFood)
        ->and((float) $selling->fee_percent)->toBe(10.0)
        ->and((float) $selling->fee)->toBe(2000.0)
        ->and((float) $selling->total_price)->toBe(20000.0)
        ->and(CartItem::where('user_id', $user->id)->count())->toBe(0);
});

test('switching back to a direct sale clears the fee', function () {
    posActingAs();
    $product = posProduct();

    posPage()->call('addProduct', $product->id, 1)
        ->call('selectChannel', SalesChannel::ShopeeFood->value)
        ->call('applyFeePercent', 10)
        ->assertSet('order.fee_percent', 10.0)
        ->call('selectChannel', SalesChannel::Direct->value)
        ->assertSet('order.fee_percent', 0.0);
});

test('a fee percentage above 100 is capped', function () {
    posActingAs();
    $product = posProduct();

    posPage()->call('addProduct', $product->id, 1)
        ->call('selectChannel', SalesChannel::GrabFood->value)
        ->call('applyFeePercent', 150)
        ->assertSet('order.fee_percent', 100.0);
});

test('an unknown channel is refused instead of stored', function () {
    posActingAs();
    $product = posProduct();

    posPage()->call('addProduct', $product->id, 1)
        ->call('selectChannel', 'foodpanda')
        ->assertDispatched('pos-toast', type: 'danger')
        ->assertSet('order.channel', SalesChannel::Direct->value);
});
