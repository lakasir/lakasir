<?php

use App\Features\PosV2;
use App\Livewire\App\Pos\Cart;
use App\Livewire\App\Pos\Catalog;
use App\Livewire\App\Pos\Payment;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\Setting;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

test('the cashier screens render the one local-first cashier', function () {
    posLaneActingAs();

    get(route('app.pos'))
        ->assertOk()
        ->assertSee('data-app-pos', false)
        ->assertSee("appPos('catalog'", false)
        ->assertSee('data-test="pos-pane"', false)
        ->assertSee('data-test="pos-pay-modal"', false)
        ->assertSee('data-test="pos-product-sheet"', false)
        ->assertDontSee('data-app-offline-pos', false);

    get(route('app.pos.cart'))->assertOk()->assertSee("appPos('cart'", false)->assertSee('data-test="pos-cart"', false);
    get(route('app.pos.payment'))->assertOk()->assertSee("appPos('payment'", false)->assertSee('data-test="pos-payment"', false);
});

test('the catalog is forbidden without create selling', function () {
    posLaneActingAs(posLaneUser([]));

    get(route('app.pos'))->assertForbidden();
});

test('the cart is forbidden without create selling', function () {
    posLaneActingAs(posLaneUser([]));

    get(route('app.pos.cart'))->assertForbidden();
});

test('payment is forbidden without create selling', function () {
    posLaneActingAs(posLaneUser([]));

    get(route('app.pos.payment'))->assertForbidden();
});

test('the catalog is forbidden while PosV2 is off', function () {
    posLaneActingAs();
    Feature::deactivate(PosV2::class);

    get(route('app.pos'))->assertForbidden();
});

test('the cashier screens send the cashier to the open-shift gate when the drawer is closed', function () {
    posLaneActingAs();
    Setting::set('cash_drawer_enabled', true);

    Livewire::test(Catalog::class)->assertRedirect(route('app.shift.open'));
    Livewire::test(Cart::class)->assertRedirect(route('app.shift.open'));
    Livewire::test(Payment::class)->assertRedirect(route('app.shift.open'));

    CashDrawer::create([
        'cash' => 0,
        'opened_by' => auth()->id(),
    ]);

    Livewire::test(Catalog::class)->assertNoRedirect();
});

test('the payment options carry the urls and a due date for credit', function () {
    posLaneActingAs();

    $options = Livewire::test(Catalog::class)->instance()->posOptions();

    expect($options['urls']['success'])->toBe(route('app.pos.success', ['record' => '__REF__']))
        ->and($options['urls']['cart'])->toBe(route('app.pos.cart'))
        ->and($options['dueDate'])->toBe(now('Asia/Jakarta')->addDays(14)->toDateString());
});
