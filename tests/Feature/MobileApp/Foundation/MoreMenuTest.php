<?php

use App\Features\Supplier;
use App\Livewire\App\Dashboard\More;
use App\Models\Tenants\User;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    fakeMobileAppRoutes([
        'app.products.index',
        'app.suppliers.index',
        'app.sellings.index',
    ]);
    Feature::activate(Supplier::class);
});

test('the owner sees every module whose route exists', function () {
    actingAs(User::firstOrFail());

    Livewire::test(More::class)
        ->assertOk()
        ->assertSeeHtml('data-test="more-app.dashboard"')
        ->assertSeeHtml('data-test="more-app.products.index"')
        ->assertSeeHtml('data-test="more-app.suppliers.index"')
        ->assertSeeHtml('data-test="more-app.sellings.index"');
});

test('every listed module has a registered route', function () {
    actingAs(User::firstOrFail());

    preg_match_all('/data-test="more-(app\.[a-z.-]+)"/', Livewire::test(More::class)->html(), $matches);

    expect($matches[1])->not->toBeEmpty();

    foreach ($matches[1] as $name) {
        expect(Route::has($name))->toBeTrue($name);
    }
});

test('modules the user may not read are hidden', function () {
    actingAs(mobileAppUser());

    Livewire::test(More::class)
        ->assertOk()
        ->assertSeeHtml('data-test="more-app.dashboard"')
        ->assertDontSeeHtml('data-test="more-app.products.index"')
        ->assertDontSeeHtml('data-test="more-app.suppliers.index"')
        ->assertDontSeeHtml('data-test="more-app.sellings.index"');
});

test('a permission shows exactly its module', function () {
    actingAs(mobileAppUser('stock@toko.test', ['read product']));

    Livewire::test(More::class)
        ->assertSeeHtml('data-test="more-app.products.index"')
        ->assertDontSeeHtml('data-test="more-app.suppliers.index"');
});

test('a module behind a feature flag is hidden while the flag is off', function () {
    actingAs(User::firstOrFail());
    Feature::deactivate(Supplier::class);

    Livewire::test(More::class)
        ->assertSeeHtml('data-test="more-app.products.index"')
        ->assertDontSeeHtml('data-test="more-app.suppliers.index"');
});

test('the bottom nav follows the same rules', function () {
    actingAs(mobileAppUser('stock@toko.test', ['read product']));

    get('/app/more')
        ->assertOk()
        ->assertSee('data-test="nav-app.products.index"', false)
        ->assertDontSee('data-test="nav-app.sellings.index"', false)
        ->assertSee('data-test="nav-app.more"', false);
});
