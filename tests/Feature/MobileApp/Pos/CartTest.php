<?php

use App\Features\Discount;
use App\Livewire\App\Pos\Cart;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\Member;
use App\Models\Tenants\Table;
use App\Models\Tenants\Voucher;
use App\Services\MobileApp\Pos\PosCart;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

function posLaneCartWith(int $qty = 1): CartItem
{
    $product = posLaneProduct();

    return app(PosCart::class)->add($product->id, $qty);
}

test('the cart renders the lines and the server totals', function () {
    posLaneActingAs();
    posLaneCartWith(2);

    get(route('app.pos.cart'))->assertOk()->assertSee(price_format(40000));
});

test('the cart is forbidden without create selling', function () {
    posLaneActingAs(posLaneUser([]));

    get(route('app.pos.cart'))->assertForbidden();
});

test('a line is edited, incremented and removed; the last removal empties the order', function () {
    posLaneActingAs();
    Feature::activate(Discount::class);
    $line = posLaneCartWith();

    $page = Livewire::test(Cart::class)
        ->call('increment', $line->id)
        ->call('editLine', $line->id)
        ->assertSet('line.qty', 2.0)
        ->set('line.qty', 3)
        ->set('line.discount', 1000)
        ->set('line.note', 'extra hot')
        ->call('saveLine');

    $line->refresh();
    expect((float) $line->qty)->toBe(3.0)
        ->and((float) $line->discount_price)->toBe(1000.0)
        ->and($line->note)->toBe('extra hot');

    app(PosCart::class)->saveNote('keep');
    $page->call('removeLine', $line->id)->assertRedirect(route('app.pos'));

    expect(CartItem::count())->toBe(0)
        ->and(app(PosCart::class)->order()['note'])->toBeNull();
});

test('order fields survive navigation: member, table, note, discount', function () {
    posLaneActingAs();
    Feature::activate(Discount::class);
    posLaneCartWith(2);
    $member = Member::create(['name' => 'Budi', 'code' => 'M01']);
    $table = Table::create(['number' => 'T1']);

    Livewire::test(Cart::class)
        ->call('selectMember', $member->id)
        ->call('selectTable', $table->id)
        ->set('orderNote', 'Bungkus')
        ->call('saveNote')
        ->set('discountAmount', 5000)
        ->call('applyDiscount');

    $cart = app(PosCart::class);
    expect($cart->order()['member_id'])->toBe($member->id)
        ->and($cart->order()['table_id'])->toBe($table->id)
        ->and($cart->order()['note'])->toBe('Bungkus')
        ->and((float) $cart->totals()['amount_due'])->toBe(35000.0);

    get(route('app.pos.cart'))->assertSee('Budi')->assertSee('T1')->assertSee('Bungkus');
});

test('a voucher is applied or refused with its reason', function () {
    posLaneActingAs();
    posLaneCartWith(2);
    Voucher::create([
        'name' => 'Promo', 'code' => 'HEMAT', 'type' => 'flat', 'nominal' => 3000, 'kuota' => 5,
        'start_date' => today()->subDay(), 'expired' => today()->addDay(), 'minimal_buying' => 0,
    ]);

    Livewire::test(Cart::class)
        ->set('voucherCode', 'NOPE')
        ->call('applyVoucher')
        ->assertNotSet('voucherError', null)
        ->set('voucherCode', 'HEMAT')
        ->call('applyVoucher')
        ->assertSet('voucherError', null);

    expect(app(PosCart::class)->totals()['voucher_applied'])->toBeTrue();
});

test('a friend price needs the permission and a reason', function () {
    posLaneActingAs(posLaneUser(['create selling']));
    posLaneCartWith(2);

    Livewire::test(Cart::class)
        ->set('customTotal', 30000)
        ->set('friendReason', 'teman')
        ->call('applyCustomTotal')
        ->assertDispatched('app-toast', type: 'danger');

    posLaneActingAs();
    posLaneCartWith(2);

    Livewire::test(Cart::class)
        ->set('customTotal', 30000)
        ->call('applyCustomTotal')
        ->assertHasErrors('friendReason')
        ->set('friendReason', 'teman')
        ->call('applyCustomTotal')
        ->assertHasNoErrors();

    expect((float) app(PosCart::class)->totals()['amount_due'])->toBe(30000.0);
});

test('pay refuses an order with issues and opens payment otherwise', function () {
    posLaneActingAs();
    Feature::activate(Discount::class);
    posLaneCartWith();
    app(PosCart::class)->applyDiscount(999999);

    Livewire::test(Cart::class)->call('checkout')->assertDispatched('app-toast', type: 'danger')->assertNoRedirect();

    app(PosCart::class)->applyDiscount(0);

    Livewire::test(Cart::class)->call('checkout')->assertRedirect(route('app.pos.payment'));
});

test('clearing the cart empties it and goes back to the catalog', function () {
    posLaneActingAs();
    posLaneCartWith();

    Livewire::test(Cart::class)->call('clear')->assertRedirect(route('app.pos'));

    expect(CartItem::count())->toBe(0);
});
