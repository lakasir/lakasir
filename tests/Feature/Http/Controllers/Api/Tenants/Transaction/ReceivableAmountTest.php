<?php

use App\Features\Discount;
use App\Features\SellingTax;
use App\Filament\Tenant\Pages\Cashier;
use App\Filament\Tenant\Resources\ReceivableResource\Pages\ViewReceivable;
use App\Filament\Tenant\Resources\ReceivableResource\RelationManagers\ReceivablePaymentsRelationManager;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\Member;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Product;
use App\Models\Tenants\Receivable;
use App\Models\Tenants\ReceivablePayment;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Models\Tenants\User;
use App\Models\Tenants\Voucher;
use App\Services\Tenants\ReceivablePaymentService;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Setting::set('selling_method', 'fifo');
    Setting::set('default_tax', 10);
    Feature::activate(Discount::class);
    Feature::activate(SellingTax::class);
    $this->user = User::firstOrFail();
    $this->member = Member::factory()->create();
    $this->product = Product::factory()->create([
        'initial_price' => 10000,
        'selling_price' => 20000,
        'stock' => 100,
    ]);
    $this->credit = PaymentMethod::create([
        'name' => 'Credit',
        'is_cash' => false,
        'is_debit' => false,
        'is_credit' => true,
        'is_wallet' => false,
    ]);
    $this->cash = PaymentMethod::where('is_cash', true)->firstOrFail();
    Voucher::factory()->create(['code' => 'HEMAT']);
});

function creditInput(array $order = [], float $lineDiscount = 0, float $downPayment = 0): array
{
    return array_merge([
        'friend_price' => false,
        'payment_method_id' => test()->credit->id,
        'member_id' => test()->member->id,
        'due_date' => now()->addMonth()->format('Y-m-d'),
        'payed_money' => $downPayment,
        'products' => [
            [
                'product_id' => test()->product->id,
                'qty' => 2,
                'discount_price' => $lineDiscount,
            ],
        ],
    ], $order);
}

function creditSale(array $order = [], float $lineDiscount = 0, float $downPayment = 0): Receivable
{
    actingAs(test()->user)
        ->postJson('/api/transaction/selling', creditInput($order, $lineDiscount, $downPayment))
        ->assertOk();

    return Receivable::latest('id')->firstOrFail();
}

dataset('credit orders', [
    'no discount' => [[], 0, 44000],
    'order discount' => [['discount_price' => 5000], 0, 38500],
    'line discount' => [[], 4000, 39600],
    'voucher' => [['voucher' => 'HEMAT'], 0, 41800],
    'friend price' => [
        [
            'friend_price' => true,
            'total_price' => 30000,
            'note' => 'friend',
        ],
        0,
        30000,
    ],
]);

test('a credit sale from the API books what the customer owes', function (array $order, float $lineDiscount, float $owed, float $downPayment) {
    $receivable = creditSale($order, $lineDiscount, $downPayment);

    expect($receivable->total_receivable)->toBe($owed)
        ->and($receivable->rest_receivable)->toBe($owed - $downPayment)
        ->and((float) $receivable->selling->grand_total_price)->toBe($owed)
        ->and((bool) $receivable->status)->toBeFalse();
})->with('credit orders')->with([
    'without down payment' => [0],
    'with down payment' => [10000],
]);

test('a credit sale from the panel cashier books what the customer owes', function (array $order, float $lineDiscount, float $owed) {
    actingAs($this->user);
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
    CartItem::factory()->create([
        'user_id' => $this->user->id,
        'product_id' => $this->product->id,
        'qty' => 2,
        'price' => 40000,
        'discount_price' => $lineDiscount,
    ]);

    $page = Livewire::test(Cashier::class)
        ->set('cartDetail.payment_method_id', $this->credit->id)
        ->set('cartDetail.member_id', $this->member->id)
        ->set('cartDetail.due_date', now()->addMonth()->format('Y-m-d'))
        ->set('cartDetail.payed_money', 10000)
        ->set('cartDetail.discount_price', (string) ($order['discount_price'] ?? '0'));

    if (isset($order['voucher'])) {
        $page->set('cartDetail.voucher', $order['voucher']);
    }

    $page->call('proceedThePayment')->assertHasNoErrors();

    $receivable = Receivable::firstOrFail();

    expect($receivable->total_receivable)->toBe($owed)
        ->and($receivable->rest_receivable)->toBe($owed - 10000);
})->with([
    'no discount' => [[], 0, 44000],
    'order discount' => [['discount_price' => 5000], 0, 38500],
    'line discount' => [[], 4000, 39600],
    'voucher' => [['voucher' => 'HEMAT'], 0, 41800],
]);

test('a credit sale with a down payment works with an API token', function () {
    $this->withToken($this->user->createToken('pos')->plainTextToken)
        ->postJson('/api/transaction/selling', creditInput(downPayment: 10000))
        ->assertOk();

    expect(ReceivablePayment::firstOrFail()->user_id)->toBe($this->user->id);
});

test('a down payment records the debt before it was paid', function () {
    $payment = creditSale(downPayment: 10000)->receivablePayments()->firstOrFail();

    expect($payment->last_receivable)->toBe(44000.0)
        ->and($payment->amount)->toBe(10000.0);
});

test('a line discount lowers the subtotal of its receivable item', function () {
    $item = creditSale(lineDiscount: 4000)->receivableItems()->firstOrFail();

    expect($item->price)->toBe(20000.0)
        ->and($item->amount)->toBe(2.0)
        ->and($item->subtotal)->toBe(36000.0);
});

test('a down payment that covers the sale leaves it paid off', function () {
    expect((bool) creditSale(downPayment: 44000)->status)->toBeTrue();
});

function receivablePay(Receivable $receivable, float $amount, string $date = '2026-12-20'): void
{
    (new ReceivablePaymentService)->create($receivable, [
        'payment_method_id' => test()->cash->id,
        'amount' => $amount,
        'date' => $date,
    ]);
}

test('a debt is paid off by the last payment, also with cents', function (array $amounts) {
    $receivable = creditSale();
    $receivable->update([
        'total_receivable' => 0.3,
        'rest_receivable' => 0.3,
    ]);

    foreach ($amounts as $amount) {
        receivablePay($receivable, $amount);
    }

    expect((bool) $receivable->fresh()->status)->toBeTrue();
})->with([
    'exact' => [[0.3]],
    'cents that add up with a float error' => [
        [
            0.1,
            0.2,
        ],
    ],
]);

test('a payment that leaves a rest does not pay the debt off', function () {
    $receivable = creditSale();
    receivablePay($receivable, 43999.99);

    expect((bool) $receivable->fresh()->status)->toBeFalse()
        ->and($receivable->fresh()->rest_receivable)->toBe(0.01);
});

test('two payments from stale pages are both subtracted', function () {
    $first = creditSale();
    $second = Receivable::findOrFail($first->id);

    receivablePay($first, 10000);
    receivablePay($second, 5000);

    expect($first->fresh()->rest_receivable)->toBe(29000.0)
        ->and(ReceivablePayment::latest('id')->firstOrFail()->last_receivable)->toBe(34000.0);
});

test('a payment that cannot be stored is reported instead of lost', function () {
    $receivable = creditSale();

    expect(fn () => (new ReceivablePaymentService)->create($receivable, [
        'payment_method_id' => 999999,
        'amount' => 1000,
        'date' => '2026-12-20',
    ]))->toThrow(QueryException::class);

    expect($receivable->fresh()->rest_receivable)->toBe(44000.0)
        ->and(ReceivablePayment::count())->toBe(0);
});

test('deleting payments restores the debt and the last billing date', function () {
    $receivable = creditSale();
    receivablePay($receivable, 10000, '2026-12-20');
    receivablePay($receivable, 34000, '2026-12-21');
    $service = new ReceivablePaymentService;

    expect((bool) $receivable->fresh()->status)->toBeTrue();

    $service->destroy(ReceivablePayment::latest('id')->firstOrFail());

    expect($receivable->fresh()->last_billing_date)->toBe('2026-12-20')
        ->and($receivable->fresh()->rest_receivable)->toBe(34000.0)
        ->and((bool) $receivable->fresh()->status)->toBeFalse();

    $service->destroy(ReceivablePayment::firstOrFail());

    expect($receivable->fresh()->last_billing_date)->toBeNull()
        ->and($receivable->fresh()->rest_receivable)->toBe(44000.0);
});

test('editing a payment keeps the rest and the status right', function () {
    $receivable = creditSale();
    receivablePay($receivable, 10000);
    $payment = ReceivablePayment::firstOrFail();

    (new ReceivablePaymentService)->update($payment, [
        'amount' => 44000,
        'date' => '2026-12-22',
    ]);

    expect($receivable->fresh()->rest_receivable)->toBe(0.0)
        ->and((bool) $receivable->fresh()->status)->toBeTrue()
        ->and($receivable->fresh()->last_billing_date)->toBe('2026-12-22');
});

test('a payment added in the panel is stored', function () {
    $receivable = creditSale(['discount_price' => 5000]);
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    Livewire::test(ViewReceivable::class, ['record' => $receivable->id])
        ->callAction('add_payment', [
            'payment_method_id' => $this->cash->id,
            'amount' => 38500,
            'date' => '2026-12-20',
        ])
        ->assertHasNoActionErrors();

    expect((bool) $receivable->fresh()->status)->toBeTrue()
        ->and(Selling::count())->toBe(1);
});

test('the panel refuses a payment that is not more than zero', function (int $amount) {
    $receivable = creditSale();
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    Livewire::test(ViewReceivable::class, ['record' => $receivable->id])
        ->callAction('add_payment', [
            'payment_method_id' => $this->cash->id,
            'amount' => $amount,
            'date' => '2026-12-20',
        ])
        ->assertHasActionErrors(['amount']);

    expect($receivable->fresh()->rest_receivable)->toBe(44000.0);
})->with([
    -5000,
    0,
    44001,
]);

test('the date of a payment larger than the rest can be edited in the panel', function () {
    $receivable = creditSale();
    receivablePay($receivable, 30000);
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    Livewire::test(ReceivablePaymentsRelationManager::class, [
        'ownerRecord' => $receivable->fresh(),
        'pageClass' => ViewReceivable::class,
    ])
        ->callTableAction('edit', ReceivablePayment::firstOrFail(), ['date' => '2026-12-21'])
        ->assertHasNoTableActionErrors();

    expect(ReceivablePayment::firstOrFail()->date)->toBe('2026-12-21')
        ->and($receivable->fresh()->rest_receivable)->toBe(14000.0);
});

test('a credit sale that costs nothing is not left unpaid', function () {
    $receivable = creditSale(['discount_price' => 40000]);

    expect($receivable->total_receivable)->toBe(0.0)
        ->and((bool) $receivable->status)->toBeTrue();
});
