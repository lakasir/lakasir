<?php

use App\Filament\Tenant\Resources\PaymentMethodResource\Pages\ListPaymentMethods;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Receivable;
use App\Models\Tenants\ReceivablePayment;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Supplier;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    actingAs(User::first());
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
});

function usageSelling(PaymentMethod $method, bool $paid = true): Selling
{
    $selling = Selling::factory()->create([
        'payment_method_id' => $method->getKey(),
        'money_changes' => 0,
        'total_qty' => 1,
        'total_price' => 1000,
        'total_discount_per_item' => 0,
        'discount_price' => 0,
    ]);

    if (! $paid) {
        $selling->is_paid = false;
        $selling->save();
    }

    return $selling;
}

function usagePurchasing(PaymentMethod $method, bool $paid = true): Purchasing
{
    return Purchasing::create([
        'supplier_id' => Supplier::create(['name' => 'Supplier'])->getKey(),
        'payment_method_id' => $method->getKey(),
        'number' => 'PO-1',
        'date' => now()->toDateString(),
        'due_date' => now()->toDateString(),
        'total_initial_price' => 1000,
        'total_selling_price' => 1000,
        'payment_status' => $paid,
    ]);
}

test('the usage column counts paid sellings only', function () {
    $method = PaymentMethod::first();

    usageSelling($method);
    usageSelling($method);
    usageSelling($method);
    usageSelling($method, paid: false);

    Livewire::test(ListPaymentMethods::class)
        ->assertTableColumnStateSet('transaction_usage', 3, $method);
});

test('paid purchases add to the usage column', function () {
    $method = PaymentMethod::first();

    usagePurchasing($method);
    usagePurchasing($method, paid: false);

    Livewire::test(ListPaymentMethods::class)
        ->assertTableColumnStateSet('transaction_usage', 1, $method);
});

test('an in-use payment method cannot be deleted while an unused one can', function () {
    $used = PaymentMethod::first();
    $unused = PaymentMethod::create(['name' => 'Unused', 'is_cash' => true]);
    usageSelling($used);

    expect($used->canBeDeleted())->toBeFalse()
        ->and($used->delete())->toBeFalse()
        ->and($used->fresh())->not->toBeNull()
        ->and($unused->canBeDeleted())->toBeTrue();

    Livewire::test(ListPaymentMethods::class)
        ->assertTableActionHidden('delete', $used)
        ->assertTableActionVisible('delete', $unused);

    expect($unused->delete())->not->toBeFalse()
        ->and(PaymentMethod::withTrashed()->find($unused->getKey())->trashed())->toBeTrue();
});

test('the last payment method cannot be deleted', function () {
    $method = PaymentMethod::first();

    expect(PaymentMethod::count())->toBe(1)
        ->and($method->canBeDeleted())->toBeFalse()
        ->and($method->delete())->toBeFalse()
        ->and(PaymentMethod::count())->toBe(1);
});

test('the bulk delete is hidden when no payment method can be deleted', function () {
    $first = PaymentMethod::first();
    $second = PaymentMethod::create(['name' => 'Second', 'is_cash' => true]);

    usageSelling($first);
    usageSelling($second);

    Livewire::test(ListPaymentMethods::class)
        ->assertTableBulkActionHidden('delete');
});

test('receivable payments count as usage and block deletion', function () {
    $method = PaymentMethod::create(['name' => 'Transfer', 'is_credit' => true]);
    $selling = usageSelling(PaymentMethod::first(), paid: false);

    $receivable = Receivable::create([
        'member_id' => $selling->member_id,
        'selling_id' => $selling->getKey(),
        'total_receivable' => 1000,
        'rest_receivable' => 500,
        'due_date' => now()->addWeek()->toDateString(),
    ]);

    ReceivablePayment::create([
        'user_id' => User::first()->getKey(),
        'payment_method_id' => $method->getKey(),
        'receivable_id' => $receivable->getKey(),
        'amount' => 500,
        'last_receivable' => 500,
        'date' => now()->toDateString(),
    ]);

    expect($method->transactionUsageCount())->toBe(1)
        ->and($method->canBeDeleted())->toBeFalse()
        ->and($method->delete())->toBeFalse();

    Livewire::test(ListPaymentMethods::class)
        ->assertTableColumnStateSet('transaction_usage', 1, $method)
        ->assertTableActionHidden('delete', $method);
});
