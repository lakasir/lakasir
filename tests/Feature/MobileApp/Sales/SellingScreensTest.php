<?php

use App\Features\PrintSellingA5;
use App\Features\ProductInitialPrice;
use App\Features\TotalRevenueInSellingTable;
use App\Livewire\App\Sellings\Index;
use App\Livewire\App\Sellings\Show;
use App\Models\Tenants\Product;
use App\Models\Tenants\User;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

test('the selling list renders paid sales only', function () {
    actingAs(User::firstOrFail());
    salesLaneSelling(['code' => 'SELLPAID01']);
    salesLaneSelling([
        'code' => 'SELLOPEN01',
        'is_paid' => false,
    ]);

    get(route('app.sellings.index'))
        ->assertOk()
        ->assertSee('SELLPAID01')
        ->assertDontSee('SELLOPEN01');
});

test('the selling list searches by code and filters by cashier and date', function () {
    $owner = User::firstOrFail();
    actingAs($owner);
    $cashier = salesLaneUser('budi@toko.test');
    salesLaneSelling(['code' => 'SELLAAA111']);
    salesLaneSelling([
        'code' => 'SELLBBB222',
        'user_id' => $cashier->id,
    ]);
    salesLaneSelling([
        'code' => 'SELLOLD333',
        'date' => now()->subDays(10),
    ]);

    Livewire::test(Index::class)
        ->set('search', 'AAA')
        ->assertSee('SELLAAA111')
        ->assertDontSee('SELLBBB222')
        ->set('search', '')
        ->set('filters.user_id', $cashier->id)
        ->assertSee('SELLBBB222')
        ->assertDontSee('SELLAAA111')
        ->call('clearFilter', 'user_id')
        ->set('filters.start_date', now()->subDay()->toDateString())
        ->assertSee('SELLAAA111')
        ->assertDontSee('SELLOLD333')
        ->call('resetList')
        ->assertSee('SELLOLD333');
});

test('the selling screens are forbidden without read selling', function () {
    $selling = salesLaneSelling();
    actingAs(salesLaneUser());

    get(route('app.sellings.index'))->assertForbidden();
    get(route('app.sellings.show', ['record' => $selling->id]))->assertForbidden();
});

test('a cashier with read selling opens the list without the overview stats', function () {
    actingAs(salesLaneUser('reader@toko.test', ['read selling']));
    salesLaneSelling(['code' => 'SELLREAD01']);

    get(route('app.sellings.index'))
        ->assertOk()
        ->assertSee('SELLREAD01')
        ->assertDontSee('data-test="sellings-overview"', false);
});

test('the owner sees the overview stats', function () {
    actingAs(User::firstOrFail());

    get(route('app.sellings.index'))
        ->assertOk()
        ->assertSee('data-test="sellings-stat-revenue"', false)
        ->assertSee('data-test="sellings-stat-sales"', false);
});

test('the total revenue card follows its feature flag', function () {
    actingAs(User::firstOrFail());
    salesLaneSelling([
        'total_price' => 82500,
        'tax_price' => 7500,
    ]);

    Feature::deactivate(TotalRevenueInSellingTable::class);
    get(route('app.sellings.index'))->assertDontSee('data-test="sellings-total-revenue"', false);

    Feature::activate(TotalRevenueInSellingTable::class);
    Livewire::test(Index::class)
        ->assertSee('data-test="sellings-total-revenue"', false)
        ->assertSet('totalRevenue', 75000.0);
});

test('the selling detail shows the sale, its items and totals', function () {
    actingAs(User::firstOrFail());
    $product = Product::factory()->create(['name' => 'Kopi Susu']);
    $selling = salesLaneSelling([
        'code' => 'SELLSHOW01',
        'customer_number' => 'C-42',
    ], $product);

    get(route('app.sellings.show', ['record' => $selling->id]))
        ->assertOk()
        ->assertSee('SELLSHOW01')
        ->assertSee('Kopi Susu')
        ->assertSee('C-42')
        ->assertSee('data-test="selling-totals"', false);
});

test('the cost columns follow the product initial price flag', function () {
    actingAs(User::firstOrFail());
    $selling = salesLaneSelling([], Product::factory()->create());

    Feature::deactivate(ProductInitialPrice::class);
    get(route('app.sellings.show', ['record' => $selling->id]))->assertDontSee('data-test="selling-total-cost"', false);

    Feature::activate(ProductInitialPrice::class);
    get(route('app.sellings.show', ['record' => $selling->id]))->assertSee('data-test="selling-total-cost"', false);
});

test('print actions are hidden without the print permission', function () {
    $selling = salesLaneSelling([], Product::factory()->create());
    actingAs(salesLaneUser('reader@toko.test', ['read selling']));

    get(route('app.sellings.show', ['record' => $selling->id]))
        ->assertOk()
        ->assertDontSee('data-test="selling-print-receipt"', false)
        ->assertDontSee('data-test="selling-print-invoice"', false);
});

test('print receipt shows with the print permission, print invoice only with the A5 flag', function () {
    $selling = salesLaneSelling([], Product::factory()->create());
    actingAs(salesLaneUser('printer@toko.test', [
        'read selling',
        'can print selling',
    ]));

    Feature::deactivate(PrintSellingA5::class);
    Livewire::test(Show::class, ['record' => $selling->id])
        ->assertSee('data-test="selling-print-receipt"', false)
        ->assertDontSee('data-test="selling-print-invoice"', false);

    Feature::activate(PrintSellingA5::class);
    Livewire::test(Show::class, ['record' => $selling->id])
        ->assertSee('data-test="selling-print-receipt"', false)
        ->assertSee('data-test="selling-print-invoice"', false);
});
