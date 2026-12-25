<?php

use App\Features\Supplier;
use App\Http\Middleware\AuthenticateMobileApp;
use App\Livewire\App\Screen;
use App\Models\Tenants\User;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Feature;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

class MobileAppProbeScreen extends Screen
{
    protected string|array|null $permission = 'read product';

    public function render()
    {
        return '<div>probe screen</div>';
    }
}

class MobileAppFlaggedProbeScreen extends Screen
{
    protected string|array|null $permission = 'read supplier';

    protected ?string $feature = Supplier::class;

    public function render()
    {
        return '<div>flagged probe screen</div>';
    }
}

beforeEach(function () {
    Route::middleware([
        'web',
        AuthenticateMobileApp::class.':web',
    ])->group(function () {
        Route::get('/app/__probe', MobileAppProbeScreen::class);
        Route::get('/app/__flagged-probe', MobileAppFlaggedProbeScreen::class);
    });
    app('router')->getRoutes()->refreshNameLookups();
});

test('a screen is forbidden without its permission', function () {
    actingAs(mobileAppUser());

    get('/app/__probe')->assertForbidden();
});

test('a screen opens with its permission, inside the mobile layout', function () {
    actingAs(mobileAppUser('stock@toko.test', ['read product']));

    get('/app/__probe')
        ->assertOk()
        ->assertSee('probe screen')
        ->assertSee('data-test="app-topbar"', false);
});

test('the owner passes every permission', function () {
    actingAs(User::firstOrFail());

    get('/app/__probe')->assertOk();
});

test('a screen behind a feature flag is forbidden while the flag is off, even for the owner', function () {
    actingAs(User::firstOrFail());

    Feature::activate(Supplier::class);
    get('/app/__flagged-probe')->assertOk();

    Feature::deactivate(Supplier::class);
    get('/app/__flagged-probe')->assertForbidden();
});
