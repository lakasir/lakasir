<?php

use App\Livewire\App\Pos\History;
use App\Livewire\App\Pos\Receipt;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Selling;
use App\Models\Tenants\User;
use App\Services\Tenants\SellingService;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

function posLaneSale(User $by): int
{
    posLaneActingAs($by);

    return app(SellingService::class)->checkout([
        'payment_method_id' => PaymentMethod::first()->id,
        'payed_money' => 50000,
        'friend_price' => false,
        'products' => [['product_id' => posLaneProduct()->id, 'qty' => 1]],
    ])->id;
}

test('the history lists today\'s paid sales and searches by code', function () {
    $id = posLaneSale(User::firstOrFail());
    $code = Selling::find($id)->code;

    get(route('app.pos.history'))->assertOk()->assertSee($code);

    Livewire::test(History::class)->set('search', 'NOPE')->assertDontSee($code);
    Livewire::test(History::class)
        ->set('filters.range', 'date')
        ->set('filters.date', now()->subYear()->toDateString())
        ->assertDontSee($code);
});

test('the history is forbidden without create selling', function () {
    posLaneActingAs(posLaneUser([]));

    get(route('app.pos.history'))->assertForbidden();
});

test('a receipt is shown and reprinted; a cashier cannot open another cashier\'s receipt', function () {
    $other = posLaneSale(User::firstOrFail());
    $cashier = posLaneUser(['create selling']);
    $own = posLaneSale($cashier);

    posLaneActingAs($cashier);
    get(route('app.pos.history.show', ['record' => $own]))->assertOk()->assertSee('data-test="pos-receipt"', false);
    get(route('app.pos.history.show', ['record' => $other]))->assertNotFound();

    $page = Livewire::test(Receipt::class, ['record' => $own])->call('printReceipt', $own)->assertSet('printSellingId', $own);
    expect($page->instance()->escposReceipt($own))->toBeArray()
        ->and($page->instance()->escposReceipt($other))->toBeNull();
});
