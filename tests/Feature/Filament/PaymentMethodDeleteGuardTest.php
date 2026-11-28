<?php

use App\Models\Tenants\PaymentMethod;
use Tests\RefreshDatabaseWithTenant;

uses(RefreshDatabaseWithTenant::class);

function trimPaymentMethods(PaymentMethod $keep): void
{
    PaymentMethod::query()->whereKeyNot($keep->getKey())->forceDelete();
}

test('the last payment method cannot be deleted', function () {
    $method = PaymentMethod::first();
    trimPaymentMethods($method);

    expect(PaymentMethod::count())->toBe(1)
        ->and($method->canBeDeleted())->toBeFalse();

    expect($method->delete())->toBeFalse()
        ->and(PaymentMethod::count())->toBe(1);
});

test('a payment method can be deleted while another remains', function () {
    $first = PaymentMethod::first();
    $second = PaymentMethod::create(['name' => 'Second', 'is_cash' => true]);

    expect(PaymentMethod::count())->toBe(2)
        ->and($first->canBeDeleted())->toBeTrue()
        ->and($first->delete())->not->toBeFalse()
        ->and(PaymentMethod::count())->toBe(1)
        ->and($second->fresh())->not->toBeNull();
});
