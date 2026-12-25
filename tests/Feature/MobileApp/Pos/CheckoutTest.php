<?php

use App\Enums\SalesChannel;
use App\Features\Voucher as VoucherFeature;
use App\Livewire\App\Pos\Success;
use App\Models\Tenants\Member;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Models\Tenants\Voucher;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

function posLaneCheckout(array $input, string $reference = 'a1b2c3d4-0000-4000-8000-000000000001'): array
{
    return [
        'client_reference' => $reference,
        'input' => $input,
    ];
}

function posLaneLocalSale(int $productId, int $methodId, array $payment = [], int $qty = 2): array
{
    return array_merge([
        'products' => [['product_id' => $productId, 'qty' => $qty, 'discount_price' => 0]],
        'member_id' => null,
        'table_id' => null,
        'discount_price' => 0,
        'voucher' => null,
        'note' => 'order note',
        'friend_price' => false,
        'channel' => 'direct',
        'payment_method_id' => $methodId,
        'payed_money' => 50000,
        'expected_total' => 40000,
    ], $payment);
}

test('a cash sale of the local cart is stored once with its client reference', function () {
    posLaneActingAs();
    $product = posLaneProduct();
    $cash = posLaneMethod([
        'name' => 'Cash POS',
        'is_cash' => true,
    ]);
    $body = posLaneCheckout(posLaneLocalSale($product->id, $cash->id));

    postJson(route('app.pos.checkout'), $body)
        ->assertCreated()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('status', 'stored')
        ->assertJsonPath('selling.money_changes', 10000)
        ->assertJsonPath('selling.is_cash', true);

    postJson(route('app.pos.checkout'), $body)->assertCreated()->assertJsonPath('selling.id', Selling::sole()->id);

    $selling = Selling::sole();
    expect($selling->client_reference)->toBe($body['client_reference'])
        ->and((float) $selling->payed_money)->toBe(50000.0)
        ->and($selling->note)->toBe('order note');
});

test('cash below the total is refused before anything is stored', function () {
    posLaneActingAs();
    $product = posLaneProduct();
    $cash = posLaneMethod([
        'name' => 'Cash POS',
        'is_cash' => true,
    ]);

    postJson(route('app.pos.checkout'), posLaneCheckout(posLaneLocalSale($product->id, $cash->id, ['payed_money' => 30000])))
        ->assertStatus(422)
        ->assertJsonPath('status', 'refused')
        ->assertJsonPath('message', __('Not enough cash'));

    expect(Selling::count())->toBe(0);
});

test('a changed total is rejected with the server totals and nothing is stored', function () {
    posLaneActingAs();
    $product = posLaneProduct();
    $cash = posLaneMethod([
        'name' => 'Cash POS',
        'is_cash' => true,
    ]);

    postJson(route('app.pos.checkout'), posLaneCheckout(posLaneLocalSale($product->id, $cash->id, [
        'expected_total' => 5000,
        'payed_money' => 100000,
    ])))
        ->assertStatus(422)
        ->assertJsonPath('status', 'rejected')
        ->assertJsonPath('total_changed', true)
        ->assertJsonPath('server.amount_due', 40000);

    expect(Selling::count())->toBe(0);
});

test('a credit sale needs a member and a due date and is stored as a receivable', function () {
    posLaneActingAs();
    $product = posLaneProduct();
    $credit = posLaneMethod([
        'name' => 'Credit',
        'is_credit' => true,
    ]);
    $member = Member::create([
        'name' => 'Ani',
        'code' => 'M02',
    ]);
    $sale = posLaneLocalSale($product->id, $credit->id, [
        'payed_money' => 0,
        'due_date' => now()->addWeek()->toDateString(),
    ]);

    postJson(route('app.pos.checkout'), posLaneCheckout($sale))
        ->assertStatus(422)
        ->assertJsonPath('message', __('Choose a member first'));

    postJson(route('app.pos.checkout'), posLaneCheckout(array_merge($sale, ['member_id' => $member->id])))
        ->assertCreated()
        ->assertJsonPath('selling.is_credit', true);

    expect(Selling::sole()->member_id)->toBe($member->id);
});

test('a delivery channel, a voucher and a friend price are kept online', function () {
    posLaneActingAs();
    Feature::activate(VoucherFeature::class);
    $product = posLaneProduct();
    $own = PaymentMethod::forChannel(SalesChannel::GoFood);
    Voucher::create([
        'name' => 'Promo',
        'code' => 'HEMAT',
        'type' => 'flat',
        'nominal' => 5000,
        'kuota' => 5,
        'start_date' => today()->subDay(),
        'expired' => today()->addDay(),
        'minimal_buying' => 0,
    ]);

    postJson(route('app.pos.checkout'), posLaneCheckout(posLaneLocalSale($product->id, $own->id, [
        'channel' => 'gofood',
        'voucher' => 'HEMAT',
        'expected_total' => 35000,
        'payed_money' => 35000,
    ])))->assertCreated();

    $selling = Selling::sole();
    expect($selling->channel)->toBe(SalesChannel::GoFood)
        ->and($selling->voucher)->toBe('HEMAT')
        ->and((float) $selling->grand_total_price)->toBe(35000.0);
});

test('a friend price sale is stored at the custom total', function () {
    posLaneActingAs();
    $product = posLaneProduct();
    $cash = posLaneMethod([
        'name' => 'Cash POS',
        'is_cash' => true,
    ]);

    postJson(route('app.pos.checkout'), posLaneCheckout(posLaneLocalSale($product->id, $cash->id, [
        'friend_price' => true,
        'total_price' => 30000,
        'note' => 'teman',
        'expected_total' => 30000,
        'payed_money' => 30000,
    ])))->assertCreated();

    expect((float) Selling::sole()->grand_total_price)->toBe(30000.0);
});

test('a closed drawer answers shift and stores nothing', function () {
    posLaneActingAs();
    $product = posLaneProduct();
    $cash = posLaneMethod([
        'name' => 'Cash POS',
        'is_cash' => true,
    ]);
    Setting::set('cash_drawer_enabled', true);

    postJson(route('app.pos.checkout'), posLaneCheckout(posLaneLocalSale($product->id, $cash->id)))
        ->assertStatus(409)
        ->assertJsonPath('status', 'shift');

    expect(Selling::count())->toBe(0);
});

test('checkout needs the cashier permission', function () {
    posLaneActingAs(posLaneUser([]));

    postJson(route('app.pos.checkout'), posLaneCheckout(['products' => [['product_id' => 1, 'qty' => 1]]]))->assertForbidden();
});

test('the success page shows a stored sale by reference or id and a device-only sale as a shell', function () {
    posLaneActingAs();
    $product = posLaneProduct();
    $cash = posLaneMethod([
        'name' => 'Cash POS',
        'is_cash' => true,
    ]);
    $body = posLaneCheckout(posLaneLocalSale($product->id, $cash->id));
    postJson(route('app.pos.checkout'), $body)->assertCreated();
    $selling = Selling::sole();

    get(route('app.pos.success', ['record' => $body['client_reference']]))->assertOk()->assertSee("appPos('success'", false)->assertSee($selling->code);
    get(route('app.pos.success', ['record' => $selling->id]))->assertOk()->assertSee($selling->code);
    get(route('app.pos.success', ['record' => 'f00dfeed-0000-4000-8000-000000000009']))->assertOk()->assertSee('data-test="pos-success"', false);

    Livewire::test(Success::class, ['record' => (string) $selling->id])
        ->assertSet('sale.code', $selling->code)
        ->call('printReceipt', $selling->id)
        ->assertSet('printSellingId', $selling->id);
});

test('the success page of an unknown sale id is not found', function () {
    posLaneActingAs();

    get(route('app.pos.success', ['record' => 999999]))->assertNotFound();
});
