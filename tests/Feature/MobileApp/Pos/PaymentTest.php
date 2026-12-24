<?php

use App\Enums\SalesChannel;
use App\Livewire\App\Pos\Payment;
use App\Livewire\App\Pos\Success;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\Member;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Services\MobileApp\Pos\PosCart;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

function posLanePayable(int $qty = 1): void
{
    posLaneActingAs();
    app(PosCart::class)->add(posLaneProduct()->id, $qty);
}

test('payment renders the snapshot', function () {
    posLanePayable(2);
    posLaneMethod(['name' => 'Cash POS', 'is_cash' => true]);

    get(route('app.pos.payment'))->assertOk()->assertSee(price_format(40000));

    Livewire::test(Payment::class)
        ->assertSet('seen.amount_due', 40000.0)
        ->assertSet('step', 'choose');
});

test('payment is forbidden without create selling', function () {
    posLaneActingAs(posLaneUser([]));

    get(route('app.pos.payment'))->assertForbidden();
});

test('payment with an empty cart goes back to the catalog', function () {
    posLaneActingAs();

    Livewire::test(Payment::class)->assertRedirect(route('app.pos'));
});

test('a cash sale is stored, the cart emptied and the success screen shown', function () {
    posLanePayable(2);
    $cash = posLaneMethod(['name' => 'Cash POS', 'is_cash' => true]);
    app(PosCart::class)->saveNote('order note');

    Livewire::test(Payment::class)
        ->call('pay', $cash->id, 30000)
        ->assertDispatched('app-toast', type: 'danger')
        ->call('pay', $cash->id, 50000)
        ->assertRedirect();

    $selling = Selling::sole();
    expect((float) $selling->payed_money)->toBe(50000.0)
        ->and((float) $selling->money_changes)->toBe(10000.0)
        ->and(CartItem::count())->toBe(0)
        ->and(app(PosCart::class)->order()['note'])->toBeNull();

    get(route('app.pos.success', ['record' => $selling->id]))->assertOk()->assertSee($selling->code)->assertSee(price_format(10000));
    Livewire::test(Success::class, ['record' => $selling->id])->call('printReceipt', $selling->id)->assertSet('printSellingId', $selling->id);
});

test('a credit sale needs a member and is stored as a receivable', function () {
    posLanePayable();
    $credit = posLaneMethod(['name' => 'Credit', 'is_credit' => true]);
    $member = Member::create(['name' => 'Ani', 'code' => 'M02']);

    $page = Livewire::test(Payment::class, ['wantedMethod' => $credit->id])
        ->assertSet('methodId', $credit->id)
        ->call('pay', $credit->id, 0, now()->addWeek()->toDateString())
        ->assertDispatched('app-toast', message: __('Choose a member first'), type: 'danger')
        ->call('selectMember', $member->id)
        ->assertSet('hasMember', true)
        ->call('pay', $credit->id, 0, now()->addWeek()->toDateString())
        ->assertRedirect();

    expect(Selling::sole()->member_id)->toBe($member->id);
});

test('a changed total is rejected and shown next to what the cashier saw', function () {
    posLanePayable();
    $cash = posLaneMethod(['name' => 'Cash POS', 'is_cash' => true]);

    Livewire::test(Payment::class)
        ->call('pay', $cash->id, 100000, null, 5000)
        ->assertSet('step', 'rejected')
        ->assertSet('rejection.total_changed', true);

    expect(Selling::count())->toBe(0);
});

test('picking a delivery channel limits the methods and the sale keeps the channel', function () {
    posLanePayable();
    posLaneMethod(['name' => 'Cash POS', 'is_cash' => true]);
    $own = PaymentMethod::forChannel(SalesChannel::GoFood);

    $page = Livewire::test(Payment::class)
        ->call('selectChannel', SalesChannel::GoFood->value)
        ->assertSet('seen.channel', 'gofood')
        ->assertSet('methodId', $own->id);

    expect(app(PosCart::class)->channel())->toBe(SalesChannel::GoFood);

    $page->call('pay', $page->get('methodId'), null)->assertRedirect();
    expect(Selling::sole()->channel)->toBe(SalesChannel::GoFood);
});

test('a sale refused for a closed drawer sends the cashier to the open-shift gate', function () {
    posLanePayable();
    $cash = posLaneMethod(['name' => 'Cash POS', 'is_cash' => true]);
    $page = Livewire::test(Payment::class);

    Setting::set('cash_drawer_enabled', true);

    $page->call('pay', $cash->id, 50000)->assertRedirect(route('app.shift.open'));
    expect(Selling::count())->toBe(0);
});
