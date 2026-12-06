<?php

use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Setting;
use App\Services\Tenants\SellingService;
use Illuminate\Support\Facades\Cache;
use Tests\RefreshDatabaseWithTenant;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

/** 'Label' => 'value' for every pair row, to assert on without depending on row order. */
function escposPairs(array $rows): array
{
    return collect($rows)->where('t', 'pair')->mapWithKeys(fn (array $r): array => [$r['left'] => $r['right']])->all();
}

test('the printer receipt has the sale, its lines and totals, formatted like the browser receipt', function () {
    posActingAs();
    $product = posProduct(['name' => 'Americano', 'selling_price' => 20000]);
    $cash = PaymentMethod::where('name', 'Cash')->first();

    $selling = app(SellingService::class)->checkout([
        'payment_method_id' => $cash->id,
        'payed_money' => 50000,
        'friend_price' => false,
        'products' => [['product_id' => $product->id, 'qty' => 2, 'note' => 'less ice']],
    ]);

    $rows = posPage()->instance()->escposReceipt($selling->id);
    $pairs = escposPairs($rows);

    expect($rows[0]['t'])->toBe('title')
        ->and(collect($rows)->pluck('t'))->toContain('header', 'footer', 'rule')
        ->and($pairs[__('Code')])->toBe($selling->code)
        ->and($pairs[__('Total')])->toBe(price_format((float) $selling->fresh()->grand_total_price))
        ->and($pairs[__('Paid')])->toBe(price_format(50000))
        ->and($pairs)->toHaveKey(__('Change'))
        ->and($pairs[__('Payment method')])->toBe($cash->name)
        ->and($pairs['  2 x '.price_format(20000)])->toBe(price_format(40000))
        ->and(collect($rows)->where('t', 'text')->pluck('text'))->toContain('Americano', '  * less ice');
});

test('the printer receipt is null for a sale that does not exist', function () {
    posActingAs();

    expect(posPage()->instance()->escposReceipt(999999))->toBeNull();
});

test('the printer shift report has the cash count and the sales by payment method', function () {
    Setting::set('cash_drawer_enabled', true);
    Cache::clear();
    posActingAs();
    $product = posProduct();
    $cash = PaymentMethod::where('name', 'Cash')->first();

    $page = posPage()->call('openShift', 100000);
    app(SellingService::class)->checkout([
        'payment_method_id' => $cash->id,
        'payed_money' => 50000,
        'friend_price' => false,
        'products' => [['product_id' => $product->id, 'qty' => 1]],
    ]);
    $page->call('startCloseShift')->call('closeShift', '115000');
    $drawer = CashDrawer::sole();

    $rows = $page->instance()->escposShiftReport($drawer->id);
    $pairs = escposPairs($rows);

    expect($pairs[__('Shift')])->toBe('#'.$drawer->id)
        ->and($pairs[__('Starting cash')])->toBe(price_format(100000))
        ->and($pairs[__('Expected cash')])->toBe(price_format(120000))
        ->and($pairs[__('Counted cash')])->toBe(price_format(115000))
        ->and($pairs[__('Difference')])->toBe(price_format(-5000))
        ->and($pairs[__('Number of sales')])->toBe('1')
        ->and($pairs[$cash->name.' (1)'])->toBe(price_format(20000));
});

test('the print buttons go through posPrint so a USB or Bluetooth printer is used when set', function () {
    posActingAs();
    $selling = app(SellingService::class)->checkout([
        'payment_method_id' => PaymentMethod::first()->id,
        'payed_money' => 50000,
        'friend_price' => false,
        'products' => [['product_id' => posProduct()->id, 'qty' => 1]],
    ]);

    posPage()->call('openHistory')->call('selectHistorySale', $selling->id)
        ->assertSeeHtml("posPrint('receipt', {$selling->id})")
        ->assertSeeHtml('data-test="history-browser-print"');
});
