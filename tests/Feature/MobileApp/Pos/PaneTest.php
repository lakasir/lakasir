<?php

use App\Features\Voucher as VoucherFeature;
use App\Livewire\App\Pos\Cart;
use App\Livewire\App\Pos\Catalog;
use App\Livewire\App\Pos\Pane;
use App\Livewire\App\Pos\Payment;
use App\Livewire\App\Pos\Success;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\Member;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Voucher;
use App\Services\MobileApp\Pos\PosCart;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

test('the catalog renders the cart pane, and the payment modal from the url', function () {
    posLaneActingAs();
    app(PosCart::class)->add(posLaneProduct(['name' => 'Kopi Pane'])->id, 2);
    posLaneMethod(['name' => 'Cash POS', 'is_cash' => true]);

    get(route('app.pos'))->assertOk()
        ->assertSee('data-test="pos-pane"', false)
        ->assertSee('data-step="cart"', false)
        ->assertSee('data-test="pos-cart"', false)
        ->assertDontSee('data-test="pos-pay-modal"', false);

    get(route('app.pos', ['pay' => 1]))->assertOk()
        ->assertSee('data-test="pos-pay-modal"', false)
        ->assertSee('data-test="pos-cart"', false)
        ->assertSee('data-test="pos-payment"', false)
        ->assertSee(price_format(40000));
});

test('a cash sale goes through the pane without leaving the catalog', function () {
    posLaneActingAs();
    $product = posLaneProduct(['name' => 'Kopi Pane']);
    $cash = posLaneMethod(['name' => 'Cash POS', 'is_cash' => true]);

    Livewire::test(Catalog::class)
        ->call('add', $product->id)
        ->call('add', $product->id)
        ->assertDispatched('app-pos-cart-changed')
        ->assertNoRedirect();

    Livewire::test(Cart::class, ['pane' => true])
        ->assertSet('pane', true)
        ->call('checkout')
        ->assertDispatched('app-pos-pane', step: 'payment')
        ->assertNoRedirect();

    $pane = Livewire::test(Pane::class)
        ->call('show', 'payment')
        ->assertSet('step', 'payment')
        ->assertSet('paying', true)
        ->assertSee('data-test="pos-pay-modal"', false)
        ->assertSee('data-test="pos-payment"', false);

    Livewire::test(Payment::class, ['pane' => true])
        ->assertSet('seen.amount_due', 40000.0)
        ->call('pay', $cash->id, 50000)
        ->assertNoRedirect()
        ->assertDispatched('app-pos-pane', step: 'success', sale: Selling::sole()->id)
        ->assertDispatched('app-pos-pane-changed');

    $selling = Selling::sole();
    expect((float) $selling->money_changes)->toBe(10000.0)
        ->and(CartItem::count())->toBe(0);

    $pane->call('show', 'success', $selling->id)
        ->assertSet('step', 'success')
        ->assertSet('sale', $selling->id)
        ->assertSee($selling->code)
        ->assertSee('data-test="pos-cart"', false)
        ->call('cartChanged')
        ->assertSet('step', 'cart')
        ->assertSet('paying', false)
        ->assertSet('sale', null)
        ->assertDontSee('data-test="pos-pay-modal"', false);

    Livewire::test(Success::class, ['record' => $selling->id, 'pane' => true])
        ->assertSee('data-test="payment-new-sale"', false)
        ->assertDontSee(route('app.pos').'"', false);
});

test('a pane sale keeps the member and the voucher', function () {
    Feature::activate(VoucherFeature::class);
    posLaneActingAs();
    app(PosCart::class)->add(posLaneProduct()->id, 2);
    $cash = posLaneMethod(['name' => 'Cash POS', 'is_cash' => true]);
    $member = Member::create(['name' => 'Ani', 'code' => 'M02']);
    Voucher::create([
        'name' => 'Promo', 'code' => 'HEMAT', 'type' => 'flat', 'nominal' => 3000, 'kuota' => 5,
        'start_date' => today()->subDay(), 'expired' => today()->addDay(), 'minimal_buying' => 0,
    ]);

    Livewire::test(Cart::class, ['pane' => true])
        ->call('selectMember', $member->id)
        ->call('applyVoucher', 'HEMAT')
        ->assertSet('voucherError', null)
        ->call('checkout')
        ->assertDispatched('app-pos-pane', step: 'payment');

    Livewire::test(Payment::class, ['pane' => true])
        ->assertSet('seen.amount_due', 37000.0)
        ->call('pay', $cash->id, 40000)
        ->assertNoRedirect()
        ->assertDispatched('app-pos-pane', step: 'success');

    $selling = Selling::sole();
    expect($selling->member_id)->toBe($member->id)
        ->and((float) $selling->money_changes)->toBe(3000.0);
});

test('the pane stays on the catalog when the cart empties or payment cannot start', function () {
    posLaneActingAs();
    app(PosCart::class)->add(posLaneProduct()->id, 1);
    $line = CartItem::sole();

    Livewire::test(Cart::class, ['pane' => true])
        ->call('removeLine', $line->id)
        ->assertNoRedirect()
        ->assertDispatched('app-pos-pane-changed')
        ->assertSee(__('Tap a product to add it.'));

    Livewire::test(Payment::class, ['pane' => true])
        ->assertNoRedirect()
        ->assertDispatched('app-pos-pane', step: 'cart')
        ->assertDispatched('app-toast', type: 'danger');

    Livewire::test(Pane::class)
        ->call('show', 'success', 999999)
        ->assertSet('step', 'cart')
        ->call('show', 'elsewhere')
        ->assertSet('step', 'cart');
});
