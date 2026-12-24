<?php

use App\Models\Tenants\CartItem;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\Member;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Services\MobileApp\Pos\PosCart;
use App\Services\MobileApp\Pos\PosShift;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\postJson;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

test('a queued cash sale is stored once with its client reference and sale time', function () {
    offlineLaneActingAs();
    $product = offlineLaneProduct();
    $cash = offlineLaneMethod(['name' => 'Cash', 'is_cash' => true]);
    $soldAt = now()->subHour()->startOfMinute();

    postJson(route('app.offline.sync'), offlineLaneSale($product, $cash, [], ['sold_at' => $soldAt->toIso8601String()]))
        ->assertCreated()
        ->assertJsonPath('status', 'synced')
        ->assertJsonPath('differences', [])
        ->assertJsonPath('selling.amount_due', 40000)
        ->assertJsonPath('selling.money_changes', 10000);

    $selling = Selling::sole();
    expect($selling->client_reference)->toBe('c0ffee00-0000-4000-8000-000000000001')
        ->and((float) $selling->payed_money)->toBe(50000.0)
        ->and($selling->sellingDetails()->count())->toBe(1)
        ->and($selling->user_id)->toBe(auth()->id())
        ->and(substr((string) $selling->date, 0, 16))->toBe($soldAt->copy()->setTimezone(config('app.timezone'))->format('Y-m-d H:i'));
});

test('replaying the same sale returns the stored sale instead of a second one', function () {
    offlineLaneActingAs();
    $product = offlineLaneProduct();
    $cash = offlineLaneMethod(['name' => 'Cash', 'is_cash' => true]);
    $payload = offlineLaneSale($product, $cash);

    $first = postJson(route('app.offline.sync'), $payload)->assertCreated()->json('selling.id');

    postJson(route('app.offline.sync'), $payload)
        ->assertOk()
        ->assertJsonPath('status', 'duplicate')
        ->assertJsonPath('selling.id', $first);

    expect(Selling::count())->toBe(1)
        ->and((float) $product->fresh()->stock)->toBe(8.0);
});

test('the server cart the offline cart started from is emptied once the sale is stored', function () {
    offlineLaneActingAs();
    $product = offlineLaneProduct();
    $other = offlineLaneProduct(['name' => 'Kept']);
    $cash = offlineLaneMethod(['name' => 'Cash', 'is_cash' => true]);
    $line = app(PosCart::class)->add($product->id, 2);
    app(PosCart::class)->saveNote('from the server');

    postJson(route('app.offline.sync'), offlineLaneSale($product, $cash, [], ['server_cart_ids' => [$line->id]]))->assertCreated();

    expect(CartItem::count())->toBe(0)
        ->and(app(PosCart::class)->order()['note'])->toBeNull();

    $kept = app(PosCart::class)->add($other->id, 1);
    postJson(route('app.offline.sync'), offlineLaneSale($product, $cash, [], ['client_reference' => 'second-sale', 'server_cart_ids' => [999999]]))->assertCreated();
    expect(CartItem::whereKey($kept->id)->exists())->toBeTrue();
});

test('syncing needs the cashier permission', function () {
    offlineLaneActingAs(offlineLaneUser([]));
    $product = offlineLaneProduct();
    $cash = offlineLaneMethod(['name' => 'Cash', 'is_cash' => true]);

    postJson(route('app.offline.sync'), offlineLaneSale($product, $cash))->assertForbidden();
    expect(Selling::count())->toBe(0);
});

test('a guest cannot sync', function () {
    postJson(route('app.offline.sync'), ['client_reference' => 'x', 'input' => ['products' => [1]]])->assertUnauthorized();
});

test('the envelope is validated', function () {
    offlineLaneActingAs();

    postJson(route('app.offline.sync'), ['client_reference' => 'bad ref!', 'input' => []])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['client_reference', 'input']);
});

test('a closed shift holds the sale until a shift is open, then it lands in the open shift', function () {
    offlineLaneActingAs();
    Setting::set('cash_drawer_enabled', true);
    $product = offlineLaneProduct();
    $cash = offlineLaneMethod(['name' => 'Cash', 'is_cash' => true]);
    $payload = offlineLaneSale($product, $cash, [], ['shift_id' => 424242]);

    postJson(route('app.offline.sync'), $payload)
        ->assertStatus(409)
        ->assertJsonPath('status', 'held')
        ->assertJsonPath('message', __('Open a shift to send this sale.'));
    expect(Selling::count())->toBe(0);

    app(PosShift::class)->open(100000);
    $drawer = CashDrawer::lastOpened()->firstOrFail();

    postJson(route('app.offline.sync'), $payload)
        ->assertCreated()
        ->assertJsonPath('status', 'synced')
        ->assertJsonPath('differences.0', ['type' => 'shift_changed', 'offline' => 424242, 'server' => $drawer->id]);

    expect(Selling::sole()->cash_drawer_id)->toBe($drawer->id);
});

test('a price changed while offline: the sale is stored as the server computes it and the gap is reported', function () {
    offlineLaneActingAs();
    $product = offlineLaneProduct(['selling_price' => 25000]);
    $cash = offlineLaneMethod(['name' => 'Cash', 'is_cash' => true]);

    postJson(route('app.offline.sync'), offlineLaneSale($product, $cash, ['payed_money' => 40000, 'expected_total' => 40000]))
        ->assertCreated()
        ->assertJsonPath('status', 'synced')
        ->assertJsonPath('differences.0', ['type' => 'total_changed', 'offline' => 40000, 'server' => 50000])
        ->assertJsonPath('differences.1', ['type' => 'cash_short', 'received' => 40000, 'recorded' => 50000, 'short' => 10000]);

    $selling = Selling::sole();
    expect((float) $selling->grand_total_price)->toBe(50000.0)
        ->and((float) $selling->payed_money)->toBe(50000.0);
});

test('a non-cash sale with a changed price pays the server total', function () {
    offlineLaneActingAs();
    $product = offlineLaneProduct(['selling_price' => 15000]);
    $card = offlineLaneMethod(['name' => 'Debit', 'is_debit' => true]);

    postJson(route('app.offline.sync'), offlineLaneSale($product, $card, ['payed_money' => 40000, 'expected_total' => 40000]))
        ->assertCreated()
        ->assertJsonPath('differences.0.type', 'total_changed');

    expect((float) Selling::sole()->payed_money)->toBe(30000.0);
});

test('not enough stock on the server refuses the sale with the reason', function () {
    offlineLaneActingAs();
    $product = offlineLaneProduct(['stock' => 1]);
    $cash = offlineLaneMethod(['name' => 'Cash', 'is_cash' => true]);

    postJson(route('app.offline.sync'), offlineLaneSale($product, $cash))
        ->assertUnprocessable()
        ->assertJsonPath('status', 'rejected')
        ->assertJsonStructure(['errors' => ['products.0.qty']]);

    expect(Selling::count())->toBe(0);
});

test('credit is online-only, and voucher, friend price and delivery channel are forced off', function () {
    offlineLaneActingAs();
    $product = offlineLaneProduct();
    $credit = offlineLaneMethod(['name' => 'Credit', 'is_credit' => true]);
    $cash = offlineLaneMethod(['name' => 'Cash', 'is_cash' => true]);
    $member = Member::create(['name' => 'Ani', 'code' => 'M01']);

    postJson(route('app.offline.sync'), offlineLaneSale($product, $credit, ['member_id' => $member->id, 'payed_money' => 0]))
        ->assertUnprocessable()
        ->assertJsonPath('status', 'rejected');

    postJson(route('app.offline.sync'), offlineLaneSale($product, $cash, [
        'voucher' => 'NOPE',
        'friend_price' => true,
        'total_price' => 1,
        'channel' => 'gofood',
    ]))->assertCreated()->assertJsonPath('differences', []);

    $selling = Selling::sole();
    expect($selling->voucher)->toBeNull()
        ->and((bool) $selling->friend_price)->toBeFalse()
        ->and($selling->channel?->value)->toBe('direct')
        ->and((float) $selling->grand_total_price)->toBe(40000.0);
});
