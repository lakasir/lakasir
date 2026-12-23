<?php

use App\Enums\SalesChannel;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Services\Tenants\ChannelFeeSettings;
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

test('the POS stores the channel and the shop fee of a delivery order', function () {
    $user = posActingAs();
    $product = posProduct();
    Setting::set(ChannelFeeSettings::percentKey(SalesChannel::GrabFood), 10);

    $page = posPage()->call('addProduct', $product->id, 1)
        ->call('startPayment')
        ->call('paymentSelectChannel', SalesChannel::GrabFood->value);

    expect($page->get('totals.fee'))->toBe(2000.0);

    $method = PaymentMethod::forChannel(SalesChannel::GrabFood);

    $page->call('pay', $method->id, 20000, null, 20000)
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
    Setting::set(ChannelFeeSettings::percentKey(SalesChannel::ShopeeFood), 10);

    posPage()->call('addProduct', $product->id, 1)
        ->call('startPayment')
        ->call('paymentSelectChannel', SalesChannel::ShopeeFood->value)
        ->assertSet('paymentSeen.fee', 2000.0)
        ->assertSet('paymentSeen.channel', SalesChannel::ShopeeFood->value)
        ->call('paymentSelectChannel', SalesChannel::Direct->value)
        ->assertSet('totals.fee', 0.0)
        ->assertSet('paymentSeen.fee', 0.0);
});

test('a client-sent fee percentage cannot beat the shop setting', function () {
    posActingAs();
    $product = posProduct();
    Setting::set(ChannelFeeSettings::percentKey(SalesChannel::GrabFood), 10);

    $page = posPage()->call('addProduct', $product->id, 1)
        ->call('startPayment')
        ->call('paymentSelectChannel', SalesChannel::GrabFood->value);

    $page->set('order.fee_percent', 100);

    expect($page->get('totals.fee'))->toBe(2000.0);
});

test('an unknown channel is refused instead of stored', function () {
    posActingAs();
    $product = posProduct();

    posPage()->call('addProduct', $product->id, 1)
        ->call('startPayment')
        ->call('paymentSelectChannel', 'foodpanda')
        ->assertDispatched('pos-toast', type: 'danger')
        ->assertSet('order.channel', SalesChannel::Direct->value);
});

test('the payment sheet shows the gross, fee and net of the chosen channel', function () {
    posActingAs();
    $product = posProduct();
    Setting::set(ChannelFeeSettings::percentKey(SalesChannel::GoFood), 10);

    $page = posPage()->call('addProduct', $product->id, 1)
        ->call('startPayment')
        ->call('paymentSelectChannel', SalesChannel::GoFood->value);

    expect($page->get('paymentSeen.fee'))->toBe(2000.0)
        ->and($page->get('paymentSeen.fee_percent'))->toBe(10.0)
        ->and($page->get('paymentSeen.channel'))->toBe(SalesChannel::GoFood->value);

    $page->assertSee(__('Net received'))
        ->assertSee(__('Gross'));
});
