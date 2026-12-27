<?php

use App\Filament\Tenant\Resources\PaymentMethodResource\Pages\EditPaymentMethod;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\CashMovement;
use App\Models\Tenants\Member;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Product;
use App\Models\Tenants\Receivable;
use App\Models\Tenants\ReceivablePayment;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Models\Tenants\User;
use App\Services\Tenants\CashDrawerService;
use App\Services\Tenants\ReceivablePaymentService;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-26 03:00:00');
    Setting::set('cash_drawer_enabled', true);
    Cache::clear();
    $this->user = User::firstOrFail();
    actingAs($this->user);
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
    $this->cash = PaymentMethod::where('is_cash', true)->firstOrFail();
    $this->transfer = PaymentMethod::create([
        'name' => 'Transfer',
        'is_debit' => true,
        'is_cash' => false,
        'is_credit' => false,
        'is_wallet' => false,
    ]);
    $this->credit = PaymentMethod::create([
        'name' => 'Credit',
        'is_credit' => true,
        'is_cash' => false,
        'is_debit' => false,
        'is_wallet' => false,
    ]);
    $this->product = Product::factory()->create([
        'initial_price' => 10000,
        'selling_price' => 50000,
        'stock' => 100,
    ]);
    $this->payments = app(ReceivablePaymentService::class);
});

afterEach(fn () => Carbon::setTestNow());

function openShift(): CashDrawer
{
    Carbon::setTestNow(now()->addHour());

    return CashDrawer::create([
        'cash' => 100000,
        'opened_by' => auth()->id(),
    ]);
}

function closeShift(CashDrawer $drawer): void
{
    $drawer->update([
        'closed_by' => auth()->id(),
        'closed_at' => now(),
        'counted_cash' => 140000,
    ]);
}

function shiftCash(CashDrawer $drawer): float
{
    return app(CashDrawerService::class)->summary($drawer->fresh())['expected_cash'];
}

function debtOf(float $downPayment = 0): Receivable
{
    test()->postJson('/api/transaction/selling', [
        'friend_price' => false,
        'payment_method_id' => test()->credit->id,
        'member_id' => Member::factory()->create()->id,
        'due_date' => '2027-01-26',
        'payed_money' => $downPayment,
        'products' => [
            [
                'product_id' => test()->product->id,
                'qty' => 1,
            ],
        ],
    ])->assertOk();

    return Receivable::latest('id')->firstOrFail();
}

function payDebt(Receivable $receivable, float $amount, ?PaymentMethod $method = null): ReceivablePayment
{
    test()->payments->create($receivable, [
        'payment_method_id' => ($method ?? test()->cash)->id,
        'amount' => $amount,
        'date' => '2026-12-26',
    ]);

    return ReceivablePayment::latest('id')->firstOrFail();
}

test('a debt paid in cash is expected in the open shift', function () {
    $shift = openShift();
    payDebt(debtOf(), 40000);

    expect(shiftCash($shift))->toBe(140000.0)
        ->and(CashMovement::sole()->reason)->toContain(Selling::sole()->code);
});

test('a down payment and a transfer do not add cash to the shift', function () {
    $shift = openShift();
    payDebt(debtOf(10000), 5000, $this->transfer);

    expect(shiftCash($shift))->toBe(100000.0)
        ->and(CashMovement::count())->toBe(0);
});

test('a cash payment without an open shift or with drawers off records no movement', function () {
    Setting::set('cash_drawer_enabled', false);
    Cache::clear();
    $receivable = debtOf();
    $shift = openShift();
    payDebt($receivable, 10000);

    Setting::set('cash_drawer_enabled', true);
    Cache::clear();
    closeShift($shift);
    payDebt($receivable, 10000);

    expect(CashMovement::count())->toBe(0)
        ->and($receivable->fresh()->rest_receivable)->toBe(30000.0);
});

test('editing or deleting a payment of the open shift corrects its cash', function () {
    $shift = openShift();
    $payment = payDebt(debtOf(), 40000);

    $this->payments->update($payment, ['amount' => 30000]);
    expect(shiftCash($shift))->toBe(130000.0);

    $this->payments->update($payment, ['date' => '2026-12-25']);
    expect(shiftCash($shift))->toBe(130000.0);

    $this->payments->update($payment, ['payment_method_id' => $this->transfer->id]);
    expect(shiftCash($shift))->toBe(100000.0);

    $this->payments->update($payment, [
        'payment_method_id' => $this->cash->id,
        'amount' => 45000,
    ]);
    expect(shiftCash($shift))->toBe(145000.0);

    $this->payments->destroy($payment);
    expect(shiftCash($shift))->toBe(100000.0);
});

test('changing a payment after its shift was closed moves no cash in any shift', function () {
    $closed = openShift();
    $receivable = debtOf();
    $edited = payDebt($receivable, 30000);
    $deleted = payDebt($receivable, 10000);
    closeShift($closed);
    $open = openShift();

    $this->payments->update($edited, ['amount' => 20000]);
    $this->payments->destroy($deleted);

    expect(shiftCash($closed))->toBe(140000.0)
        ->and(shiftCash($open))->toBe(100000.0)
        ->and($receivable->fresh()->rest_receivable)->toBe(30000.0);
});

test('a payment above the rest of the debt is refused and stores nothing', function () {
    $shift = openShift();
    $receivable = debtOf();
    $stale = Receivable::findOrFail($receivable->id);
    $payment = payDebt($receivable, 40000);

    expect(fn () => payDebt($stale, 20000))->toThrow(ValidationException::class)
        ->and(fn () => $this->payments->update($payment, ['amount' => 50001]))->toThrow(ValidationException::class)
        ->and($receivable->fresh()->rest_receivable)->toBe(10000.0)
        ->and($payment->fresh()->amount)->toBe(40000.0)
        ->and(shiftCash($shift))->toBe(140000.0);
});

test('a debt that is already overpaid can still be corrected', function () {
    openShift();
    $receivable = debtOf();
    $payment = payDebt($receivable, 50000);
    $payment->update(['amount' => 60000]);
    $receivable->update(['rest_receivable' => -10000]);

    $this->payments->update($payment, ['date' => '2026-12-25']);
    expect($receivable->fresh()->rest_receivable)->toBe(-10000.0);

    $this->payments->update($payment, ['amount' => 50000]);
    expect($receivable->fresh()->rest_receivable)->toBe(0.0);
});

test('the API refuses a down payment above the total and stores no sale', function () {
    openShift();

    $this->postJson('/api/transaction/selling', [
        'friend_price' => false,
        'payment_method_id' => $this->credit->id,
        'member_id' => Member::factory()->create()->id,
        'due_date' => '2027-01-26',
        'payed_money' => 60000,
        'products' => [
            [
                'product_id' => $this->product->id,
                'qty' => 1,
            ],
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors('payed_money');

    expect(Selling::count())->toBe(0)
        ->and(Receivable::count())->toBe(0)
        ->and($this->product->fresh()->stock)->toBe(100.0);
});

test('a used payment method cannot switch between cash and not cash', function () {
    $shift = openShift();
    $this->postJson('/api/transaction/selling', [
        'friend_price' => false,
        'payment_method_id' => $this->cash->id,
        'payed_money' => 50000,
        'products' => [
            [
                'product_id' => $this->product->id,
                'qty' => 1,
            ],
        ],
    ])->assertOk();
    closeShift($shift);

    Livewire::test(EditPaymentMethod::class, ['record' => $this->cash->id])
        ->fillForm([
            'is_cash' => false,
            'is_debit' => true,
        ])
        ->call('save')
        ->assertHasErrors('data.is_cash');

    expect(shiftCash($shift))->toBe(150000.0);

    $this->cash->fresh()->update(['name' => 'Tunai']);
    $this->transfer->update([
        'is_cash' => true,
        'is_debit' => false,
    ]);
    expect($this->cash->fresh()->name)->toBe('Tunai')
        ->and($this->transfer->fresh()->type)->toBe('cash');
});

test('a sale keeps its payment method after the method was deleted', function () {
    $shift = openShift();
    $selling = Selling::factory()->create([
        'payment_method_id' => $this->cash->id,
        'payed_money' => 20000,
        'money_changes' => 0,
        'total_price' => 20000,
        'total_qty' => 1,
    ]);
    PaymentMethod::whereKey($this->cash->id)->update(['deleted_at' => now()]);

    expect($selling->fresh()->paymentMethod->name)->toBe('Cash')
        ->and(shiftCash($shift))->toBe(120000.0);
});
