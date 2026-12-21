<?php

use App\Models\Tenants\CartItem;
use App\Models\Tenants\Member;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use Illuminate\Support\Facades\Cache;
use Tests\RefreshDatabaseWithTenant;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

function payMethod(array $flags): PaymentMethod
{
    return PaymentMethod::create(array_merge([
        'name' => 'Method',
        'is_cash' => false,
        'is_debit' => false,
        'is_credit' => false,
        'is_wallet' => false,
        'is_qris' => false,
    ], $flags));
}

function cashMethod(): PaymentMethod
{
    return payMethod(['name' => 'Cash POS', 'is_cash' => true]);
}

/** A page with one product (20.000) × qty in the cart. */
function payPage(float $qty = 1): array
{
    $user = posActingAs();
    $product = posProduct();
    $page = posPage()->call('addProduct', $product->id, $qty);

    return [$page, $user, $product];
}

test('startPayment opens the sheet with a snapshot of the totals', function () {
    [$page] = payPage(2);
    $cash = cashMethod();

    $page->call('startPayment')
        ->assertDispatched('pos-open-sheet', name: 'payment')
        ->assertSet('paymentStep', 'choose')
        ->assertSet('paymentSeen.amount_due', 40000.0);

    expect(collect($page->get('paymentMethodList'))->pluck('id'))->toContain($cash->id)
        ->and($page->get('paymentMethodId'))->not->toBeNull();
});

test('startPayment can preselect a method, as when coming back from the member sheet', function () {
    [$page] = payPage();
    cashMethod();
    $credit = payMethod(['name' => 'Credit', 'is_credit' => true]);

    $page->call('startPayment', $credit->id)
        ->assertSet('paymentMethodId', $credit->id);
});

test('startPayment with an empty cart is refused', function () {
    posActingAs();

    posPage()
        ->call('startPayment')
        ->assertDispatched('pos-toast', type: 'danger')
        ->assertNotDispatched('pos-open-sheet');
});

test('quick amounts are the exact amount then the next round banknote amounts', function () {
    posActingAs();

    expect(posPage()->instance()->paymentQuickAmounts(61000))
        ->toBe([61000.0, 62000.0, 65000.0, 70000.0, 80000.0, 100000.0]);
});

test('a cash checkout records the server totals and change and empties the cart', function () {
    [$page, $user] = payPage();
    $cash = cashMethod();

    $page->call('startPayment')
        ->call('pay', $cash->id, 50000, null, 20000)
        ->assertSet('paymentStep', 'success')
        ->assertSet('paymentResult.change', 30000.0)
        ->assertSet('paymentResult.total', 20000.0)
        ->assertSet('paymentResult.method', 'Cash POS');

    $selling = Selling::sole();
    expect((float) $selling->total_price)->toBe(20000.0)
        ->and((float) $selling->payed_money)->toBe(50000.0)
        ->and((float) $selling->money_changes)->toBe(30000.0)
        ->and($selling->payment_method_id)->toBe($cash->id)
        ->and($page->get('paymentResult.id'))->toBe($selling->id)
        ->and(CartItem::where('user_id', $user->id)->count())->toBe(0);
});

test('cash below the amount due is refused', function () {
    [$page, $user] = payPage();
    $cash = cashMethod();

    $page->call('startPayment')
        ->call('pay', $cash->id, 10000, null, 20000)
        ->assertDispatched('pos-toast', type: 'danger')
        ->assertSet('paymentStep', 'choose');

    expect(Selling::count())->toBe(0)
        ->and(CartItem::where('user_id', $user->id)->count())->toBe(1);
});

test('QR and other methods are paid in full', function (array $flags) {
    [$page] = payPage();
    $method = payMethod($flags);

    $page->call('startPayment')
        ->call('pay', $method->id, 0, null, 20000)
        ->assertSet('paymentStep', 'success');

    $selling = Selling::sole();
    expect((float) $selling->payed_money)->toBe(20000.0)
        ->and((float) $selling->money_changes)->toBe(0.0);
})->with([
    'qr' => [['name' => 'QRIS', 'is_qris' => true]],
    'other' => [['name' => 'Debit card', 'is_debit' => true]],
]);

test('a credit sale without a member or a due date is refused', function () {
    [$page] = payPage();
    $credit = payMethod(['name' => 'Credit', 'is_credit' => true]);

    $page->call('startPayment')
        ->call('pay', $credit->id, 0, now()->addDays(14)->toDateString(), 20000)
        ->assertDispatched('pos-toast', type: 'danger')
        ->assertSet('paymentStep', 'choose');

    $page->set('order.member_id', Member::factory()->create()->id)
        ->call('pay', $credit->id, 0, null, 20000)
        ->assertSet('paymentStep', 'choose');

    expect(Selling::count())->toBe(0);
});

test('a credit sale to a member with a due date is recorded with no change', function () {
    [$page] = payPage();
    $credit = payMethod(['name' => 'Credit', 'is_credit' => true]);
    $member = Member::factory()->create();

    $page->set('order.member_id', $member->id)
        ->call('startPayment')
        ->call('pay', $credit->id, 0, now()->addDays(14)->toDateString(), 20000)
        ->assertSet('paymentStep', 'success')
        ->assertSet('paymentResult.is_credit', true);

    $selling = Selling::sole();
    expect($selling->member_id)->toBe($member->id)
        ->and((float) $selling->money_changes)->toBe(0.0)
        ->and((float) $selling->payed_money)->toBe(0.0);
});

test('a total that changed is rejected with the server totals and the cart is kept', function () {
    [$page, $user] = payPage();
    $cash = cashMethod();

    // The cashier saw 15.000 (e.g. before a price change); the server total is 20.000.
    $page->call('startPayment')
        ->set('paymentSeen.amount_due', 15000.0)
        ->call('pay', $cash->id, 20000, null, 15000)
        ->assertSet('paymentStep', 'rejected')
        ->assertSet('paymentRejection.total_changed', true)
        ->assertSet('paymentRejection.server.amount_due', 20000.0)
        ->assertSee(__('The total changed'));

    expect(Selling::count())->toBe(0)
        ->and(CartItem::where('user_id', $user->id)->count())->toBe(1)
        ->and($page->get('paymentRejection.messages'))->not->toBeEmpty();
});

test('a closed cash drawer refuses the sale and closes the sheet', function () {
    [$page, $user] = payPage();
    $cash = cashMethod();
    Setting::set('cash_drawer_enabled', true);
    Cache::clear();

    $page->call('pay', $cash->id, 20000, null, 20000)
        ->assertDispatched('pos-toast', type: 'danger')
        ->assertDispatched('pos-close-sheet')
        ->assertSet('paymentStep', 'choose');

    expect(Selling::count())->toBe(0)
        ->and(CartItem::where('user_id', $user->id)->count())->toBe(1);
});

test('the payment sheet renders each method type', function () {
    [$page] = payPage();
    cashMethod();
    payMethod(['name' => 'QRIS', 'is_qris' => true]);
    payMethod(['name' => 'Credit', 'is_credit' => true]);

    $page->call('startPayment')
        ->assertOk()
        ->assertSee('QRIS')
        ->assertSee(__('Choose a member first'))
        ->assertSee(__('Quick amount'));
});

test('the cash received takes keyboard input and Enter pays', function () {
    [$page] = payPage();
    cashMethod();

    $html = $page->call('startPayment')
        ->assertSeeHtml('@keydown.window.capture="keyboard($event)"')
        ->assertSeeHtml('x-on:pos-keypad-enter="$refs.paySubmit.click()"')
        ->assertSeeHtml('x-ref="paySubmit"')
        ->html();

    expect($html)->toMatch('/<div tabindex="0"[^>]*>\s*<span class="text-pos-muted">'.preg_quote(__('Cash received'), '/').'/');
});
