<?php

use App\Enums\SalesChannel;
use App\Filament\Tenant\Pages\Cashier;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Product;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Models\Tenants\User;
use App\Services\Tenants\ChannelFeeSettings;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Setting::set('selling_method', 'fifo');
    Cache::clear();
    $this->user = User::first();
    $product = Product::factory()->create([
        'initial_price' => 10000,
        'selling_price' => 20000,
        'stock' => 10,
    ]);
    CartItem::factory()->create([
        'user_id' => $this->user->id,
        'product_id' => $product->id,
        'qty' => 1,
        'price' => 20000,
        'discount_price' => 0,
    ]);

    actingAs($this->user);
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    $this->cashier = Livewire::test(Cashier::class)
        ->set('cartDetail.payment_method_id', PaymentMethod::first()->id)
        ->set('cartDetail.payed_money', 20000)
        ->set('cartDetail.discount_price', '0');
});

test('the cashier stores the channel and the shop fee of a delivery order', function () {
    Setting::set(ChannelFeeSettings::percentKey(SalesChannel::GrabFood), 20);

    $grab = PaymentMethod::forChannel(SalesChannel::GrabFood);

    $this->cashier
        ->set('channel', SalesChannel::GrabFood->value)
        ->call('selectChannel', SalesChannel::GrabFood->value)
        ->set('cartDetail.payment_method_id', $grab->id)
        ->call('proceedThePayment')
        ->assertHasNoErrors();

    $selling = Selling::sole();
    expect($selling->channel)->toBe(SalesChannel::GrabFood)
        ->and((float) $selling->fee_percent)->toBe(20.0)
        ->and((float) $selling->fee)->toBe(4000.0)
        ->and((float) $selling->total_price)->toBe(20000.0);
});

test('the selected channel does not survive a completed sale', function () {
    Setting::set(ChannelFeeSettings::percentKey(SalesChannel::GrabFood), 20);
    $grab = PaymentMethod::forChannel(SalesChannel::GrabFood);

    $this->cashier
        ->call('selectChannel', SalesChannel::GrabFood->value)
        ->set('cartDetail.payment_method_id', $grab->id)
        ->call('proceedThePayment')
        ->assertHasNoErrors();

    expect($this->cashier->get('channel'))->toBe(SalesChannel::Direct->value);
});

test('the cashier stores no fee on a direct sale even when the channel was a delivery one', function () {
    $this->cashier
        ->set('channel', SalesChannel::Direct->value)
        ->call('proceedThePayment')
        ->assertHasNoErrors();

    $selling = Selling::sole();
    expect($selling->channel)->toBe(SalesChannel::Direct)
        ->and((float) $selling->fee)->toBe(0.0);
});

test('an unknown channel is refused by the cashier', function () {
    $this->cashier
        ->set('channel', 'foodpanda')
        ->call('proceedThePayment')
        ->assertHasErrors(['channel']);

    expect(Selling::count())->toBe(0);
});
