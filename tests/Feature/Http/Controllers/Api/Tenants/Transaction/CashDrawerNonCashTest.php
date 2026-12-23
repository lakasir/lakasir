<?php

use App\Enums\SalesChannel;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Selling;
use App\Models\Tenants\User;
use App\Services\Tenants\CashDrawerService;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    $this->user = User::first();
    actingAs($this->user);
    CashDrawer::create(['cash' => 100000, 'opened_by' => $this->user->getKey()]);
});

function nonCashSelling(PaymentMethod $method, array $attributes = []): Selling
{
    return Selling::factory()->create(array_merge([
        'payment_method_id' => $method->getKey(),
        'cash_drawer_id' => CashDrawer::lastOpened()->first()->getKey(),
        'payed_money' => 50000,
        'money_changes' => 0,
        'total_price' => 50000,
        'total_qty' => 1,
        'total_discount_per_item' => 0,
        'discount_price' => 0,
    ], $attributes));
}

test('a method flagged cash and qris is not counted as cash in the drawer', function () {
    $ambiguous = PaymentMethod::create(['name' => 'QRIS cash', 'is_cash' => true, 'is_qris' => true]);

    expect($ambiguous->type)->toBe(PaymentMethod::TYPE_QR);

    nonCashSelling($ambiguous);

    $summary = app(CashDrawerService::class)->summary(CashDrawer::lastOpened()->first());

    expect($summary['cash_sales'])->toBe(0.0)
        ->and($summary['expected_cash'])->toBe(100000.0)
        ->and(collect($summary['non_cash'])->keyBy('name')->get('QRIS cash')['gross'])->toEqual(50000.0);
});

test('cash methods feed the expected cash while non-cash does not', function () {
    $cash = PaymentMethod::where('name', 'Cash')->first();
    $transfer = PaymentMethod::create(['name' => 'Bank transfer', 'is_debit' => true]);

    nonCashSelling($cash);
    nonCashSelling($transfer, ['payed_money' => 30000, 'total_price' => 30000]);

    $summary = app(CashDrawerService::class)->summary(CashDrawer::lastOpened()->first());

    expect($summary['cash_sales'])->toBe(50000.0)
        ->and($summary['expected_cash'])->toBe(150000.0)
        ->and(collect($summary['cash_methods'])->pluck('name')->all())->toBe(['Cash'])
        ->and(collect($summary['non_cash'])->pluck('name')->all())->toBe(['Bank transfer']);
});

test('a delivery channel reports gross, fee and net', function () {
    $cash = PaymentMethod::where('name', 'Cash')->first();

    nonCashSelling($cash, ['channel' => 'gofood', 'fee' => 10000]);

    $row = collect(app(CashDrawerService::class)->summary(CashDrawer::lastOpened()->first())['non_cash'])
        ->keyBy('channel')
        ->get('gofood');

    expect($row['gross'])->toEqual(50000.0)
        ->and($row['fee'])->toEqual(10000.0)
        ->and($row['net'])->toEqual(40000.0);
});

test('the sales total includes both groups while the expected cash includes only cash', function () {
    $cash = PaymentMethod::where('name', 'Cash')->first();
    $qris = PaymentMethod::create(['name' => 'QRIS', 'is_qris' => true]);

    nonCashSelling($cash);
    nonCashSelling($qris, ['payed_money' => 30000, 'total_price' => 30000]);

    $summary = app(CashDrawerService::class)->summary(CashDrawer::lastOpened()->first());

    expect($summary['sales_total'])->toBe(80000.0)
        ->and($summary['expected_cash'])->toBe(150000.0);
});

test('the old payment_methods and channels keys stay, so the mobile POS still lists the breakdown', function () {
    $cash = PaymentMethod::where('name', 'Cash')->first();
    $qris = PaymentMethod::create(['name' => 'QRIS', 'is_qris' => true]);

    nonCashSelling($cash);
    nonCashSelling($qris, ['payed_money' => 30000, 'total_price' => 30000]);
    nonCashSelling($qris, [
        'payed_money' => 50000,
        'total_price' => 50000,
        'channel' => SalesChannel::GoFood->value,
        'fee' => 10000,
    ]);

    $summary = app(CashDrawerService::class)->summary(CashDrawer::lastOpened()->first());

    expect($summary['payment_methods'])->toHaveCount(2)
        ->and($summary['channels'])->toHaveCount(1);

    $methods = collect($summary['payment_methods'])->keyBy('name');

    expect($methods['Cash']['total'])->toEqual(50000.0)
        ->and($methods['QRIS']['total'])->toEqual(30000.0)
        ->and($summary['channels'][0]['channel'])->toBe(SalesChannel::GoFood->value);
});
