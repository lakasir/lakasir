<?php

use App\Jobs\RunAppUpdate;
use App\Livewire\App\Settings\Update;
use App\Models\Company;
use App\Models\Tenants\User;
use App\Services\UpdateChecker;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabaseWithTenant::class);

function integrationLaneFakeUpdates(): void
{
    $checker = Mockery::mock(UpdateChecker::class);
    $checker->shouldReceive('getCurrentVersion')->andReturn('1.0.0');
    $checker->shouldReceive('isUpdateAvailable')->andReturn(true);
    $checker->shouldReceive('getLatestVersion')->andReturn('1.1.0');
    $checker->shouldReceive('getChangelogLines')->andReturn(['- Faster checkout']);
    app()->instance(UpdateChecker::class, $checker);
}

function integrationLaneUser(array $permissions = []): User
{
    $user = User::create([
        'name' => 'Staff',
        'email' => 'staff-integration@toko.test',
        'password' => bcrypt('password'),
    ]);
    $user->companies()->syncWithoutDetaching([Company::currentId() => ['is_owner' => false]]);

    if ($permissions !== []) {
        $user->givePermissionTo($permissions);
    }

    return $user->fresh();
}

test('every app request selects the filament tenant panel', function () {
    actingAs(User::firstOrFail());
    Filament::setCurrentPanel(null);

    get(route('app.dashboard'))->assertOk();

    expect(Filament::getCurrentPanel()?->getId())->toBe('tenant');
});

test('the layout renders the offline badge, the barcode scanner and print markers', function () {
    actingAs(User::firstOrFail());

    get(route('app.dashboard'))
        ->assertOk()
        ->assertSee('data-test="app-offline-badge"', false)
        ->assertSee('data-test="barcode-scanner"', false)
        ->assertSee('data-app-chrome', false);
});

test('the shop switcher is reachable from the top bar and more when the user has several shops', function () {
    $user = User::firstOrFail();
    $current = Company::getCurrent();
    $second = Company::create([
        'name' => 'Cabang Integrasi',
        'enabled' => true,
    ]);
    $user->companies()->syncWithoutDetaching([$second->id => ['is_owner' => true]]);
    $current->makeCurrent();
    actingAs($user);

    get(route('app.more'))
        ->assertOk()
        ->assertSee('data-test="app-topbar-shop"', false)
        ->assertSee('data-test="more-switch-shop"', false);
});

test('the shop switcher entry is hidden with a single shop', function () {
    actingAs(User::firstOrFail());

    get(route('app.more'))
        ->assertOk()
        ->assertDontSee('data-test="app-topbar-shop"', false)
        ->assertDontSee('data-test="more-switch-shop"', false);
});

test('the update page opens for the owner and is listed in more', function () {
    config(['app.hosted' => false]);
    integrationLaneFakeUpdates();
    actingAs(User::firstOrFail());

    get(route('app.settings.update'))->assertOk()->assertSee('v1.1.0')->assertSee('Faster checkout');
    get(route('app.more'))->assertSee('data-test="more-app.settings.update"', false);
});

test('the update page is forbidden on a hosted shop', function () {
    config(['app.hosted' => true]);
    integrationLaneFakeUpdates();
    actingAs(User::firstOrFail());

    get(route('app.settings.update'))->assertForbidden();
});

test('the update entry is hidden from more on a hosted shop', function () {
    config(['app.hosted' => true]);
    actingAs(User::firstOrFail());

    get(route('app.more'))->assertOk()->assertDontSee('data-test="more-app.settings.update"', false);
});

test('the update page is forbidden without can update app', function () {
    config(['app.hosted' => false]);
    integrationLaneFakeUpdates();
    actingAs(integrationLaneUser(['read product']));

    get(route('app.settings.update'))->assertForbidden();
});

test('installing an update dispatches the update job', function () {
    config(['app.hosted' => false]);
    integrationLaneFakeUpdates();
    Bus::fake();
    actingAs(User::firstOrFail());

    Livewire::test(Update::class)->call('updateApp');

    Bus::assertDispatched(RunAppUpdate::class);
});
