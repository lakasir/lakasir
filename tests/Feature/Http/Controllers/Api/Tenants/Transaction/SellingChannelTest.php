<?php

use App\Enums\SalesChannel;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Product;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Models\Tenants\User;
use App\Services\Tenants\ChannelFeeSettings;
use Illuminate\Support\Facades\Cache;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Setting::set('selling_method', 'fifo');
    Cache::clear();
    $this->user = User::first();
    $this->product = Product::factory()->create([
        'initial_price' => 10000,
        'selling_price' => 25000,
        'stock' => 20,
    ]);
});

function channelSell(array $payload)
{
    return actingAs(test()->user)->postJson('/api/transaction/selling', array_merge([
        'friend_price' => false,
        'payment_method_id' => PaymentMethod::first()->id,
        'payed_money' => 100000,
        'products' => [['product_id' => test()->product->id, 'qty' => 2]],
    ], $payload));
}

test('a delivery channel stores the channel and the shop fee without touching the total', function () {
    Setting::set(ChannelFeeSettings::percentKey(SalesChannel::GrabFood), 10);

    channelSell(['channel' => 'grabfood', 'payment_method_id' => PaymentMethod::forChannel(SalesChannel::GrabFood)->id])->assertOk();

    $selling = Selling::sole();
    expect($selling->channel)->toBe(SalesChannel::GrabFood)
        ->and((float) $selling->fee_percent)->toBe(10.0)
        ->and((float) $selling->fee)->toBe(5000.0)
        ->and((float) $selling->total_price)->toBe(50000.0)
        ->and((float) $selling->grand_total_price)->toBe(50000.0)
        ->and((float) $selling->net_total_price)->toBe(45000.0)
        ->and((float) $selling->money_changes)->toBe(50000.0);
});

test('a sale without a channel is a direct sale and carries no fee', function () {
    Setting::set(ChannelFeeSettings::percentKey(SalesChannel::GoFood), 10);

    channelSell(['fee_percent' => 10])->assertOk();

    $selling = Selling::sole();
    expect($selling->channel)->toBe(SalesChannel::Direct)
        ->and((float) $selling->fee)->toBe(0.0)
        ->and((float) $selling->fee_percent)->toBe(0.0);
});

test('an unknown channel is rejected', function () {
    channelSell(['channel' => 'foodpanda'])->assertStatus(422);

    expect(Selling::count())->toBe(0);
});

test('a client-sent fee is ignored: the shop setting decides', function () {
    Setting::set(ChannelFeeSettings::percentKey(SalesChannel::ShopeeFood), 10);

    channelSell([
        'channel' => 'shopeefood',
        'payment_method_id' => PaymentMethod::forChannel(SalesChannel::ShopeeFood)->id,
        'fee' => 999,
        'fee_percent' => 90,
    ])->assertOk();

    $selling = Selling::sole();
    expect((float) $selling->fee)->toBe(5000.0)
        ->and((float) $selling->fee_percent)->toBe(10.0);
});

test('a delivery sale recorded with another channel method is refused', function () {
    channelSell([
        'channel' => 'gofood',
        'payment_method_id' => PaymentMethod::forChannel(SalesChannel::GrabFood)->id,
    ])->assertStatus(422)->assertJsonValidationErrors('payment_method_id');

    expect(Selling::count())->toBe(0);
});

test('the selling resource exposes channel, fee and the net total', function () {
    Setting::set(ChannelFeeSettings::percentKey(SalesChannel::TikTokShop), 10);

    channelSell([
        'channel' => 'tiktokshop',
        'payment_method_id' => PaymentMethod::forChannel(SalesChannel::TikTokShop)->id,
    ])->assertOk();

    actingAs($this->user)->getJson('/api/transaction/selling')
        ->assertOk()
        ->assertJsonPath('data.data.0.channel', 'tiktokshop')
        ->assertJsonPath('data.data.0.fee', 5000)
        ->assertJsonPath('data.data.0.grand_total_price', 50000)
        ->assertJsonPath('data.data.0.net_total_price', 45000);
});

test('every channel case is accepted', function (string $channel) {
    $case = SalesChannel::from($channel);
    $method = $case->isDelivery()
        ? PaymentMethod::forChannel($case)->id
        : PaymentMethod::first()->id;

    channelSell(['channel' => $channel, 'payment_method_id' => $method])->assertOk();
})->with(array_column(SalesChannel::cases(), 'value'));
