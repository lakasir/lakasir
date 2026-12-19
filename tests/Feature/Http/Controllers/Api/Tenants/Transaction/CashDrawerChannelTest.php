<?php

use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Selling;
use App\Models\Tenants\User;
use App\Services\Tenants\CashDrawerService;
use Tests\RefreshDatabaseWithTenant;

uses(RefreshDatabaseWithTenant::class);

function openDrawer(float $cash): void
{
    CashDrawer::create(['cash' => $cash, 'opened_by' => User::first()->getKey()]);
}

function channelDrawerSelling(PaymentMethod $method, array $attributes = []): Selling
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

test('a delivery-channel sale is kept out of the expected cash', function () {
    openDrawer(100000);
    $cash = PaymentMethod::where('name', 'Cash')->first();

    channelDrawerSelling($cash);
    channelDrawerSelling($cash, ['channel' => 'grabfood', 'fee' => 10000]);

    $summary = app(CashDrawerService::class)->summary(CashDrawer::lastOpened()->first());

    expect($summary['cash_sales'])->toBe(50000.0)
        ->and($summary['expected_cash'])->toBe(150000.0)
        ->and($summary['sales_count'])->toBe(2)
        ->and($summary['sales_total'])->toBe(100000.0);
});

test('a delivery-channel sale is listed per channel with its fee', function () {
    openDrawer(0);
    $cash = PaymentMethod::where('name', 'Cash')->first();

    channelDrawerSelling($cash, ['channel' => 'grabfood', 'fee' => 10000]);
    channelDrawerSelling($cash, ['channel' => 'shopeefood', 'fee' => 5000]);

    $summary = app(CashDrawerService::class)->summary(CashDrawer::lastOpened()->first());

    expect($summary['channels'])->toHaveCount(2)
        ->and(collect($summary['channels'])->keyBy('channel')->get('grabfood')['name'])->toBe('GrabFood')
        ->and(collect($summary['channels'])->keyBy('channel')->get('grabfood')['total'])->toEqual(50000.0)
        ->and(collect($summary['channels'])->keyBy('channel')->get('grabfood')['fee'])->toEqual(10000.0)
        ->and($summary['cash_sales'])->toBe(0.0);
});

test('a direct sale on a cash method still counts as cash', function () {
    openDrawer(0);
    $cash = PaymentMethod::where('name', 'Cash')->first();

    channelDrawerSelling($cash);

    $summary = app(CashDrawerService::class)->summary(CashDrawer::lastOpened()->first());

    expect($summary['cash_sales'])->toBe(50000.0)
        ->and($summary['channels'])->toBe([]);
});
