<?php

use App\Enums\SalesChannel;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Product;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Models\Tenants\User;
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

test('a delivery channel stores the channel and the fee without touching the total', function () {
    channelSell(['channel' => 'grabfood', 'fee_percent' => 10])->assertOk();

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

test('a fee percentage above 100 is rejected', function () {
    channelSell(['channel' => 'shopeefood', 'fee_percent' => 120])
        ->assertStatus(422)
        ->assertJsonValidationErrors('fee_percent');

    expect(Selling::count())->toBe(0);
});

test('a negative fee percentage is rejected', function () {
    channelSell(['channel' => 'shopeefood', 'fee_percent' => -1])
        ->assertStatus(422)
        ->assertJsonValidationErrors('fee_percent');
});

test('the selling resource exposes channel, fee and the net total', function () {
    channelSell(['channel' => 'tiktokshop', 'fee_percent' => 10])->assertOk();

    actingAs($this->user)->getJson('/api/transaction/selling')
        ->assertOk()
        ->assertJsonPath('data.data.0.channel', 'tiktokshop')
        ->assertJsonPath('data.data.0.fee', 5000)
        ->assertJsonPath('data.data.0.grand_total_price', 50000)
        ->assertJsonPath('data.data.0.net_total_price', 45000);
});

test('every channel case is accepted', function (string $channel) {
    channelSell(['channel' => $channel])->assertOk();
})->with(array_column(SalesChannel::cases(), 'value'));
