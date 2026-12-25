<?php

use App\Livewire\App\Reports\Index;
use App\Livewire\App\Reports\PurchasingReport;
use App\Livewire\App\Reports\SellingReport;
use App\Models\Tenants\Product;
use App\Models\Tenants\User;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

test('the report index lists only the reports the user may generate', function () {
    actingAs(salesLaneUser('report@toko.test', [
        'access report',
        'generate selling report',
    ]));

    get(route('app.reports.index'))
        ->assertOk()
        ->assertSee('data-test="report-link-selling"', false)
        ->assertDontSee('data-test="report-link-product"', false)
        ->assertDontSee('data-test="report-link-purchasing"', false);
});

test('the report index is forbidden without access report', function () {
    actingAs(salesLaneUser());

    get(route('app.reports.index'))->assertForbidden();
});

test('a report screen is forbidden without its generate permission', function (string $type) {
    actingAs(salesLaneUser('report@toko.test', ['access report']));

    get(route('app.reports.'.$type))->assertForbidden();
})->with([
    'selling',
    'product',
    'cashier',
    'purchasing',
]);

test('a report screen opens with its generate permission', function (string $type) {
    actingAs(salesLaneUser('report@toko.test', [
        'access report',
        "generate {$type} report",
    ]));

    get(route('app.reports.'.$type))->assertOk()->assertSee('data-test="report-summary"', false);
})->with([
    'selling',
    'product',
    'cashier',
    'purchasing',
]);

test('the owner opens every report with today as the default window', function (string $type) {
    actingAs(User::firstOrFail());
    salesLaneSelling(['code' => 'SELLREPORT1'], Product::factory()->create(['name' => 'Teh Manis']));

    get(route('app.reports.'.$type))
        ->assertOk()
        ->assertSee('data-test="report-totals"', false);
})->with([
    'selling',
    'product',
    'cashier',
    'purchasing',
]);

test('the selling report shows the sales of the chosen window', function () {
    actingAs(User::firstOrFail());
    salesLaneSelling(['code' => 'SELLREPORT1'], Product::factory()->create(['name' => 'Teh Manis']));

    Livewire::test(SellingReport::class)
        ->set('startDate', now()->toDateString())
        ->set('endDate', now()->addDay()->toDateString())
        ->call('generate')
        ->assertSee('Teh Manis')
        ->set('startDate', now()->subDays(10)->toDateString())
        ->set('endDate', now()->subDays(9)->toDateString())
        ->call('generate')
        ->assertDontSee('Teh Manis');
});

test('generating a report validates the dates', function () {
    actingAs(User::firstOrFail());

    Livewire::test(PurchasingReport::class)
        ->set('startDate', '')
        ->call('generate')
        ->assertHasErrors('startDate')
        ->call('downloadPdf')
        ->assertHasErrors('startDate');
});

test('download as PDF goes to the report controller route with the window', function () {
    actingAs(User::firstOrFail());
    $start = now()->subDays(3)->toDateString();
    $end = now()->toDateString();

    Livewire::test(SellingReport::class)
        ->set('startDate', $start)
        ->set('endDate', $end)
        ->call('downloadPdf')
        ->assertRedirect(route('selling-report.generate', [
            'start_date' => $start,
            'end_date' => $end,
        ]));
});

test('the report index renders for the owner', function () {
    actingAs(User::firstOrFail());

    Livewire::test(Index::class)
        ->assertSee('data-test="report-link-cashier"', false);
});
