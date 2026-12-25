<?php

use App\Features\Receivable as ReceivableFeature;
use App\Livewire\App\Receivables\Index;
use App\Livewire\App\Receivables\Show;
use App\Models\Tenants\ReceivablePayment;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Feature::activate(ReceivableFeature::class);
});

test('the receivable list renders with stats and filters by status', function () {
    actingAs(purchasingLaneOwner());
    $unpaid = purchasingLaneReceivable([], 'Budi Utang');
    $paid = purchasingLaneReceivable([
        'status' => true,
        'rest_receivable' => 0,
    ], 'Siti Lunas');
    $row = fn ($receivable) => 'data-test="receivable-'.$receivable->id.'"';

    get(route('app.receivables.index'))->assertOk()->assertSee('Budi Utang')->assertSee('Siti Lunas');

    $list = Livewire::test(Index::class);
    expect($list->instance()->stats)->toBe([
        'total' => 200000.0,
        'rest' => 100000.0,
        'members' => 2,
    ]);

    $list->set('filters.status', 'unpaid')->assertSee($row($unpaid), false)->assertDontSee($row($paid), false)
        ->set('filters.status', 'paid')->assertSee($row($paid), false)->assertDontSee($row($unpaid), false)
        ->set('filters.status', '')
        ->set('search', 'Siti')->assertSee($row($paid), false)->assertDontSee($row($unpaid), false);
});

test('the receivable screens are forbidden without read receivable', function () {
    $receivable = purchasingLaneReceivable();
    actingAs(purchasingLaneUser());

    get(route('app.receivables.index'))->assertForbidden();
    get(route('app.receivables.show', ['record' => $receivable->id]))->assertForbidden();
});

test('the receivable screens are forbidden while the feature is off', function () {
    $receivable = purchasingLaneReceivable();
    actingAs(purchasingLaneOwner());
    Feature::deactivate(ReceivableFeature::class);

    get(route('app.receivables.index'))->assertForbidden();
    get(route('app.receivables.show', ['record' => $receivable->id]))->assertForbidden();
});

test('a receivable reader sees the items but not the payments', function () {
    $receivable = purchasingLaneReceivable();
    actingAs(purchasingLaneUser(permissions: ['read receivable']));

    get(route('app.receivables.show', ['record' => $receivable->id]))
        ->assertOk()
        ->assertSee('Gula Pasir')
        ->assertDontSee('data-test="receivable-add-payment"', false)
        ->assertDontSee('data-test="tab-payments"', false);

    Livewire::test(Show::class, ['record' => $receivable->id])->call('openAddPayment')->assertForbidden();
});

test('a payment is added, capped at the rest, and settles the receivable', function () {
    actingAs(purchasingLaneOwner());
    $receivable = purchasingLaneReceivable();
    $method = purchasingLanePaymentMethod();

    $screen = Livewire::test(Show::class, ['record' => $receivable->id])
        ->call('openAddPayment')
        ->assertSet('payment.amount', 100000.0)
        ->set('payment.payment_method_id', $method->id)
        ->set('payment.amount', 150000)
        ->call('savePayment')
        ->assertHasErrors('payment.amount')
        ->set('payment.amount', 40000)
        ->call('savePayment')
        ->assertHasNoErrors()
        ->assertSet('tab', 'payments');

    expect((float) $receivable->fresh()->rest_receivable)->toBe(60000.0)
        ->and((bool) $receivable->fresh()->status)->toBeFalse();

    $screen->call('openAddPayment')
        ->set('payment.payment_method_id', $method->id)
        ->call('savePayment')
        ->assertHasNoErrors();

    expect((float) $receivable->fresh()->rest_receivable)->toBe(0.0)
        ->and((bool) $receivable->fresh()->status)->toBeTrue()
        ->and(ReceivablePayment::where('receivable_id', $receivable->id)->count())->toBe(2);
});

test('a payment is edited and deleted through the receivable payment service', function () {
    actingAs(purchasingLaneOwner());
    $receivable = purchasingLaneReceivable();
    $method = purchasingLanePaymentMethod();

    $screen = Livewire::test(Show::class, ['record' => $receivable->id])
        ->call('openAddPayment')
        ->set('payment.payment_method_id', $method->id)
        ->set('payment.amount', 30000)
        ->call('savePayment');

    $payment = ReceivablePayment::where('receivable_id', $receivable->id)->sole();

    $screen->call('openEditPayment', $payment->id)
        ->assertSet('payment.amount', 30000.0)
        ->set('payment.amount', 50000)
        ->call('savePayment')
        ->assertHasNoErrors();

    expect((float) $payment->fresh()->amount)->toBe(50000.0)
        ->and((float) $receivable->fresh()->rest_receivable)->toBe(50000.0);

    $screen->call('confirmDelete', $payment->id, 'x')
        ->assertDispatched('app-confirm')
        ->call('deleteRecord', $payment->id)
        ->assertDispatched('app-toast');

    expect(ReceivablePayment::find($payment->id))->toBeNull()
        ->and((float) $receivable->fresh()->rest_receivable)->toBe(100000.0);
});

test('payment edit and delete need their own permissions', function () {
    $receivable = purchasingLaneReceivable();
    $payment = ReceivablePayment::create([
        'receivable_id' => $receivable->id,
        'payment_method_id' => purchasingLanePaymentMethod()->id,
        'user_id' => purchasingLaneOwner()->id,
        'amount' => 10000,
        'last_receivable' => 100000,
        'date' => now()->toDateString(),
    ]);
    actingAs(purchasingLaneUser(permissions: [
        'read receivable',
        'read receivable payment',
    ]));

    get(route('app.receivables.show', ['record' => $receivable->id]))->assertOk();

    Livewire::test(Show::class, ['record' => $receivable->id])
        ->set('tab', 'payments')
        ->assertSee('data-test="payment-'.$payment->id.'"', false)
        ->assertDontSee('data-test="payment-edit-'.$payment->id.'"', false)
        ->call('openEditPayment', $payment->id)
        ->assertForbidden();

    Livewire::test(Show::class, ['record' => $receivable->id])
        ->call('deleteRecord', $payment->id)
        ->assertForbidden();
});
