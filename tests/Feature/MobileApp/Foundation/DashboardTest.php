<?php

use App\Livewire\App\Dashboard\Index;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Selling;
use App\Models\Tenants\User;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

test('the dashboard renders the overview for the owner', function () {
    actingAs(User::firstOrFail());

    get('/app')
        ->assertOk()
        ->assertSeeLivewire(Index::class)
        ->assertSee(__('Today total revenue'))
        ->assertSee(__('Sales today'))
        ->assertSee(__('Discount today'))
        ->assertSee(__('Todays best selling product'))
        ->assertSee(__('Expired product'))
        ->assertSee('data-test="app-bottom-nav"', false);
});

test('today revenue is the DashboardService revenue of paid sales', function () {
    $user = User::firstOrFail();
    actingAs($user);

    Selling::factory()->create([
        'code' => 'SELL0001',
        'user_id' => $user->id,
        'payment_method_id' => PaymentMethod::where('name', 'Cash')->first()->id,
        'payed_money' => 50000,
        'money_changes' => 0,
        'total_price' => 50000,
        'total_qty' => 1,
        'is_paid' => true,
    ]);

    get('/app')
        ->assertOk()
        ->assertSee(price_format(50000));
});

test('the overview stats follow the widget permissions', function () {
    actingAs(mobileAppUser());

    get('/app')
        ->assertOk()
        ->assertDontSee(__('Today total revenue'))
        ->assertDontSee('data-test="stat-unpaid"', false)
        ->assertDontSee(__('Sales today'))
        ->assertDontSee(__('Todays best selling product'));
});

test('a user with only the sales overview sees the sales stats but not the revenue', function () {
    actingAs(mobileAppUser('sales@toko.test', ['read sales overview']));

    get('/app')
        ->assertOk()
        ->assertSee(__('Sales today'))
        ->assertSee(__('Todays best selling product'))
        ->assertDontSee(__('Today total revenue'));
});
