<?php

use App\Enums\SalesChannel;
use App\Livewire\App\Settings\Channel;
use App\Livewire\App\Settings\General;
use App\Livewire\App\Settings\Printer;
use App\Models\Tenants\About;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Setting;
use App\Services\Tenants\ChannelFeeSettings;
use App\Services\Tenants\InitialPriceLock;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

test('settings screens are forbidden without their Filament permissions', function (string $route) {
    actingAs(adminLaneUser());

    get(route($route))->assertForbidden();
})->with([
    'app.settings.general',
    'app.settings.channel',
    'app.settings.printer',
]);

test('settings screens open with their Filament permissions', function (string $route, string $permission) {
    actingAs(adminLaneUser([$permission]));

    get(route($route))->assertOk()->assertDontSee('data-test="tab-feature"', false);
})->with([
    ['app.settings.general', 'access general setting'],
    ['app.settings.channel', 'access channel setting'],
    ['app.settings.printer', 'access printer'],
]);

test('the about tab saves through the about service', function () {
    actingAs(adminLaneOwner());

    Livewire::test(General::class)
        ->set('about.shop_name', '')
        ->call('saveAbout')
        ->assertHasErrors('about.shop_name')
        ->set('about.shop_name', 'Toko Sentosa')
        ->set('about.business_type', 'other')
        ->set('about.shop_location', 'Bandung')
        ->call('saveAbout')
        ->assertHasErrors('about.other_business_type')
        ->set('about.other_business_type', 'Bengkel')
        ->call('saveAbout')
        ->assertHasNoErrors()
        ->assertDispatched('app-toast');

    expect(About::first())->shop_name->toBe('Toko Sentosa')->other_business_type->toBe('Bengkel');
});

test('the app tab skips cash drawer keys without enable cash drawer', function () {
    Setting::set('cash_drawer_enabled', '0');
    actingAs(adminLaneUser(['access general setting']));

    Livewire::test(General::class)
        ->set('tab', 'app')
        ->set('setting.currency', 'USD')
        ->set('setting.default_tax', 11)
        ->set('setting.cash_drawer_enabled', '1')
        ->call('saveApp')
        ->assertHasNoErrors();

    expect(Setting::get('currency'))->toBe('USD')
        ->and((float) Setting::get('default_tax'))->toBe(11.0)
        ->and(Setting::get('cash_drawer_enabled'))->toBe('0');

    actingAs(adminLaneOwner());

    Livewire::test(General::class)
        ->set('setting.cash_drawer_enabled', '1')
        ->set('setting.shift_reminder_hours', 6)
        ->call('saveApp');

    expect(Setting::get('cash_drawer_enabled'))->toBe('1')
        ->and((int) Setting::get('shift_reminder_hours'))->toBe(6);
});

test('hiding the initial price needs enable secure initial price', function () {
    actingAs(adminLaneUser(['access general setting']));

    Livewire::test(General::class)
        ->set('tab', 'app')
        ->assertDontSeeHtml('data-test="setting-secure-initial-price"')
        ->set('setting.secure_initial_price_enabled', true)
        ->call('saveApp')
        ->assertHasNoErrors();

    expect((bool) Setting::get('secure_initial_price_enabled'))->toBeFalse();

    actingAs(adminLaneUser(['access general setting', 'enable secure initial price'], 'manager@toko.test'));

    Livewire::test(General::class)
        ->set('tab', 'app')
        ->assertSeeHtml('data-test="setting-secure-initial-price"')
        ->set('setting.secure_initial_price_enabled', true)
        ->call('saveApp')
        ->assertHasNoErrors()
        ->assertSet('setting.secure_initial_price_enabled', true);

    expect(InitialPriceLock::locked())->toBeTrue();

    Livewire::test(General::class)
        ->set('setting.secure_initial_price_enabled', false)
        ->call('saveApp')
        ->assertHasNoErrors();

    expect(InitialPriceLock::locked())->toBeFalse();
});

test('the owner sets one initial price password for the shop', function () {
    $owner = adminLaneOwner();
    $owner->update(['password' => bcrypt('password')]);
    $cashier = adminLaneUser();
    actingAs($owner);
    $save = fn (string $login, string $password, ?string $confirmation = null) => Livewire::test(General::class)
        ->set('tab', 'app')
        ->set('setting.secure_initial_price_enabled', true)
        ->assertSeeHtml('data-test="setting-price-password"')
        ->set('pricePassword.current', $login)
        ->set('pricePassword.password', $password)
        ->set('pricePassword.password_confirmation', $confirmation ?? $password)
        ->call('saveApp');

    $save('', 'secret')->assertHasErrors('pricePassword.current');
    $save('password', 'secret', 'other')->assertHasErrors('pricePassword.password');
    $save('wrong', 'secret')->assertHasErrors('pricePassword.current');
    expect(InitialPriceLock::hasPassword())->toBeFalse();

    $save('password', 'secret')->assertHasNoErrors()->assertSet('pricePassword.password', '');
    $save('password', 'changed')->assertHasNoErrors();

    actingAs($cashier);
    expect(InitialPriceLock::unlock($cashier, 'password'))->not->toBeNull()
        ->and(InitialPriceLock::unlock($cashier, 'secret'))->not->toBeNull()
        ->and(InitialPriceLock::unlock($cashier, 'changed'))->toBeNull()
        ->and(InitialPriceLock::locked())->toBeFalse();
});

test('only the owner sets the initial price password', function () {
    Setting::set('secure_initial_price_enabled', true);
    actingAs(adminLaneUser(['access general setting', 'enable secure initial price']));

    Livewire::test(General::class)
        ->set('tab', 'app')
        ->assertSeeHtml('data-test="setting-secure-initial-price"')
        ->assertDontSeeHtml('data-test="setting-price-password"')
        ->set('pricePassword.current', 'password')
        ->set('pricePassword.password', 'secret')
        ->set('pricePassword.password_confirmation', 'secret')
        ->call('saveApp');

    expect(InitialPriceLock::hasPassword())->toBeFalse();
});

test('the login password shows the initial price only to who may manage it', function () {
    Setting::set('secure_initial_price_enabled', true);

    actingAs($cashier = adminLaneUser());
    expect(InitialPriceLock::unlock($cashier, 'password'))->toBe(__('The shop owner has not set an initial price password yet.'))
        ->and(InitialPriceLock::locked())->toBeTrue();

    actingAs($manager = adminLaneUser(['enable secure initial price'], 'manager@toko.test'));
    expect(InitialPriceLock::unlock($manager, 'password'))->toBeNull()
        ->and(InitialPriceLock::locked())->toBeFalse();
});

test('feature flags are toggled only with access feature flag', function () {
    actingAs(adminLaneOwner());
    Feature::deactivate('voucher');

    Livewire::test(General::class)
        ->set('tab', 'feature')
        ->set('flags.voucher', true)
        ->call('saveFeature');

    expect(Feature::active('voucher'))->toBeTrue();

    actingAs(adminLaneUser(['access general setting']));

    Livewire::test(General::class)
        ->set('flags.voucher', false)
        ->call('saveFeature')
        ->assertForbidden();
});

test('channel fees are saved and create the channel payment method', function () {
    actingAs(adminLaneOwner());

    Livewire::test(Channel::class)
        ->set('ppn', 11)
        ->set('channels.gofood.percent', 20)
        ->set('channels.gofood.fixed', 1000)
        ->set('channels.grabfood.percent', 150)
        ->call('save')
        ->assertHasErrors('channels.grabfood.percent')
        ->set('channels.grabfood.percent', 0)
        ->call('save')
        ->assertHasNoErrors();

    $settings = app(ChannelFeeSettings::class);
    expect($settings->percent(SalesChannel::GoFood))->toBe(20.0)
        ->and($settings->fixed(SalesChannel::GoFood))->toBe(1000.0)
        ->and($settings->ppn())->toBe(11.0)
        ->and(PaymentMethod::where('channel', 'gofood')->exists())->toBeTrue()
        ->and(PaymentMethod::where('channel', 'grabfood')->exists())->toBeFalse();
});

test('the printer form validates like the Filament page', function () {
    actingAs(adminLaneOwner());

    Livewire::test(Printer::class)
        ->call('validateInput')
        ->assertHasErrors([
            'data.name',
            'data.printer',
        ])
        ->set('data.name', 'Kasir 1')
        ->set('data.driver', 'browser')
        ->call('validateInput')
        ->assertHasNoErrors();
});
