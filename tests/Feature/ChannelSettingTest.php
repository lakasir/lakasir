<?php

use App\Enums\SalesChannel;
use App\Filament\Tenant\Pages\ChannelSetting;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Product;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Models\Tenants\User;
use App\Services\Tenants\CashDrawerService;
use App\Services\Tenants\ChannelFeeSettings;
use App\Services\Tenants\SellingService;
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
    actingAs($this->user);
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
    $this->product = Product::factory()->create([
        'initial_price' => 10000,
        'selling_price' => 50000,
        'stock' => 20,
    ]);
});

function channelSellingRow(array $attributes = []): array
{
    return array_merge([
        'payment_method_id' => PaymentMethod::first()->getKey(),
        'payed_money' => 50000,
        'money_changes' => 0,
        'total_price' => 50000,
        'total_qty' => 1,
        'total_discount_per_item' => 0,
        'discount_price' => 0,
    ], $attributes);
}

function channelFeeSale(array $payload = []): array
{
    return app(SellingService::class)->calculate(array_merge([
        'friend_price' => false,
        'payment_method_id' => PaymentMethod::first()->id,
        'payed_money' => 0,
        'products' => [['product_id' => test()->product->id, 'qty' => 1]],
    ], $payload));
}

test('gofood is a delivery channel with its own label', function () {
    expect(SalesChannel::GoFood->label())->toBe('GoFood')
        ->and(SalesChannel::GoFood->isDelivery())->toBeTrue()
        ->and(SalesChannel::options())->toHaveKey('gofood');
});

test('a stored grabfood row still casts to GrabFood after gofood is added', function () {
    $selling = Selling::factory()->create(channelSellingRow(['channel' => 'grabfood']));

    expect($selling->fresh()->channel)->toBe(SalesChannel::GrabFood);
});

test('the channel setting page saves percent, fixed and vat', function () {
    Livewire::test(ChannelSetting::class)
        ->assertOk()
        ->fillForm([
            'ppn' => 11,
            'channels.gofood.percent' => 20,
            'channels.gofood.fixed' => 1000,
        ])
        ->call('save')
        ->assertHasNoErrors();

    $settings = app(ChannelFeeSettings::class);

    expect($settings->percent(SalesChannel::GoFood))->toBe(20.0)
        ->and($settings->fixed(SalesChannel::GoFood))->toBe(1000.0)
        ->and($settings->ppn())->toBe(11.0);
});

test('a channel without settings charges no fee', function () {
    $totals = channelFeeSale(['channel' => SalesChannel::GoFood->value]);

    expect($totals['fee'])->toBe(0.0);
});

test('the fee is percent plus fixed plus vat, so the effective rate moves with the cart', function (float $price, float $expected) {
    $settings = app(ChannelFeeSettings::class);
    $settings->percent(SalesChannel::GoFood);
    Setting::set(ChannelFeeSettings::percentKey(SalesChannel::GoFood), 20);
    Setting::set(ChannelFeeSettings::fixedKey(SalesChannel::GoFood), 1000);
    Setting::set(ChannelFeeSettings::PPN_KEY, 11);

    expect($settings->feeFor(SalesChannel::GoFood, $price))->toBe($expected);
})->with([
    [50000.0, 12100.0],
    [30000.0, 7660.0],
]);

test('vat zero changes nothing', function () {
    Setting::set(ChannelFeeSettings::percentKey(SalesChannel::GoFood), 20);
    Setting::set(ChannelFeeSettings::fixedKey(SalesChannel::GoFood), 1000);
    Setting::set(ChannelFeeSettings::PPN_KEY, 0);

    expect(app(ChannelFeeSettings::class)->feeFor(SalesChannel::GoFood, 50000.0))->toBe(11000.0);
});

test('the settings feed the sale and the nominal fee is stored', function () {
    Setting::set(ChannelFeeSettings::percentKey(SalesChannel::GoFood), 20);
    Setting::set(ChannelFeeSettings::fixedKey(SalesChannel::GoFood), 1000);
    Setting::set(ChannelFeeSettings::PPN_KEY, 11);

    $totals = channelFeeSale(['channel' => SalesChannel::GoFood->value]);

    expect($totals['fee'])->toBe(12100.0)
        ->and($totals['fee_percent'])->toBe(20.0);
});

test('a client-sent fee or fee percentage is ignored: the settings decide', function () {
    Setting::set(ChannelFeeSettings::percentKey(SalesChannel::GoFood), 20);

    $totals = channelFeeSale([
        'channel' => SalesChannel::GoFood->value,
        'fee' => 7777,
        'fee_percent' => 1,
        'fee_fixed' => 1,
    ]);

    expect($totals['fee'])->toBe(10000.0)
        ->and($totals['fee_percent'])->toBe(20.0);
});

test('a friend price sale still computes the fee from the normal total', function () {
    Setting::set(ChannelFeeSettings::percentKey(SalesChannel::GoFood), 20);

    $totals = channelFeeSale([
        'channel' => SalesChannel::GoFood->value,
        'friend_price' => true,
        'total_price' => 20000,
        'note' => 'family',
    ]);

    expect($totals['amount_due'])->toBe(20000.0)
        ->and($totals['fee'])->toBe(10000.0);
});

test('a gofood sale is a delivery sale: kept out of the expected cash and listed per channel', function () {
    $method = PaymentMethod::first();
    CashDrawer::create(['cash' => 0, 'opened_by' => $this->user->getKey()]);

    Selling::factory()->create(channelSellingRow([
        'cash_drawer_id' => CashDrawer::lastOpened()->first()->getKey(),
        'channel' => 'gofood',
        'fee' => 5000,
    ]));

    $summary = app(CashDrawerService::class)->summary(CashDrawer::lastOpened()->first());

    expect($summary['cash_sales'])->toBe(0.0)
        ->and(collect($summary['non_cash'])->keyBy('channel')->get('gofood')['name'])->toBe('GoFood')
        ->and(collect($summary['non_cash'])->keyBy('channel')->get('gofood')['fee'])->toEqual(5000.0);
});

test('enabling a delivery channel creates its payment method once', function () {
    PaymentMethod::withTrashed()->forceDelete();

    $save = fn () => Livewire::test(ChannelSetting::class)
        ->fillForm(['channels.gofood.percent' => 20])
        ->call('save')
        ->assertHasNoErrors();

    $save();
    $save();

    $method = PaymentMethod::query()->where('channel', SalesChannel::GoFood->value)->sole();
    expect($method->name)->toBe(SalesChannel::GoFood->label());
});

test('a channel sale offers only its own method and the channel-less methods', function () {
    require_once __DIR__.'/Livewire/Pos/helpers.php';

    $cash = PaymentMethod::create(['name' => 'Cash', 'is_cash' => true]);
    $qris = PaymentMethod::create(['name' => 'QRIS', 'is_cash' => false, 'is_qris' => true]);
    $gofood = PaymentMethod::forChannel(SalesChannel::GoFood);
    $grabfood = PaymentMethod::forChannel(SalesChannel::GrabFood);

    CartItem::factory()->create([
        'user_id' => $this->user->id,
        'product_id' => $this->product->id,
        'qty' => 1,
        'price' => 50000,
        'discount_price' => 0,
    ]);

    $page = posPage()->call('startPayment')
        ->call('paymentSelectChannel', SalesChannel::GoFood->value);

    $offered = collect($page->get('paymentMethodList'))->pluck('id');

    expect($offered)->toContain($qris->id)
        ->and($offered)->toContain($gofood->id)
        ->and($offered)->not->toContain($cash->id)
        ->and($offered)->not->toContain($grabfood->id)
        ->and($page->get('paymentMethodId'))->toBe($gofood->id)
        ->and($page->get('totals.channel'))->toBe(SalesChannel::GoFood->value);
});

test('a direct sale still offers every channel-less method including cash', function () {
    require_once __DIR__.'/Livewire/Pos/helpers.php';

    $cash = PaymentMethod::create(['name' => 'Cash', 'is_cash' => true]);
    $qris = PaymentMethod::create(['name' => 'QRIS', 'is_cash' => false, 'is_qris' => true]);
    $gofood = PaymentMethod::forChannel(SalesChannel::GoFood);

    CartItem::factory()->create([
        'user_id' => $this->user->id,
        'product_id' => $this->product->id,
        'qty' => 1,
        'price' => 50000,
        'discount_price' => 0,
    ]);

    $page = posPage()->call('startPayment');

    $offered = collect($page->get('paymentMethodList'))->pluck('id');

    expect($offered)->toContain($cash->id)
        ->and($offered)->toContain($qris->id)
        ->and($offered)->not->toContain($gofood->id);
});

test('a delivery sale recorded with another channel method is refused', function () {
    $grabfood = PaymentMethod::forChannel(SalesChannel::GrabFood);

    $errors = validator(
        ['payment_method_id' => $grabfood->id, 'channel' => SalesChannel::GoFood->value],
        app(SellingService::class)->rules(['payment_method_id' => $grabfood->id, 'channel' => SalesChannel::GoFood->value]),
    )->errors();

    expect($errors->has('payment_method_id'))->toBeTrue();
});

test('a channel sale accepts its own method and a channel-less method', function (string $method) {
    $gofood = PaymentMethod::forChannel(SalesChannel::GoFood);
    $qris = PaymentMethod::create(['name' => 'QRIS', 'is_cash' => false, 'is_qris' => true]);
    $id = $method === 'own' ? $gofood->id : $qris->id;

    $errors = validator(
        ['payment_method_id' => $id, 'channel' => SalesChannel::GoFood->value],
        app(SellingService::class)->rules(['payment_method_id' => $id, 'channel' => SalesChannel::GoFood->value]),
    )->errors();

    expect($errors->has('payment_method_id'))->toBeFalse();
})->with(['own', 'shared']);

test('a delivery sale cannot be paid with cash, and a direct sale cannot use another channel method', function (string $channel) {
    $cash = PaymentMethod::create(['name' => 'Cash', 'is_cash' => true]);
    $gofood = PaymentMethod::forChannel(SalesChannel::GoFood);
    $id = $channel === SalesChannel::GoFood->value ? $cash->id : $gofood->id;

    $errors = validator(
        ['payment_method_id' => $id],
        app(SellingService::class)->rules(['payment_method_id' => $id, 'channel' => $channel]),
    )->errors();

    expect($errors->has('payment_method_id'))->toBeTrue();
})->with([SalesChannel::GoFood->value, SalesChannel::Direct->value]);
