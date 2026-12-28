<?php

use App\Filament\Tenant\Resources\SellingResource\Pages\ListSellings;
use App\Filament\Tenant\Resources\SellingResource\Widgets\SellingOverview;
use App\Filament\Tenant\Widgets\TodaysBestSellingProduct;
use App\Models\Company;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Product;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Stock;
use App\Models\Tenants\Supplier;
use App\Models\Tenants\User;
use App\Services\Tenants\CashierReportService;
use App\Services\Tenants\DashboardService;
use App\Services\Tenants\ProductReportService;
use App\Services\Tenants\PurchasingReportService;
use App\Services\Tenants\SellingReportService;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-26 10:00:00', 'Asia/Jakarta')->utc());
    $this->user = User::firstOrFail();
    $this->user->profile()->updateOrCreate([], ['timezone' => 'Asia/Jakarta']);
    actingAs($this->user->fresh());
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
    $this->product = Product::factory()->create([
        'name' => 'Kopi',
        'stock' => 100,
    ]);
});

afterEach(fn () => Carbon::setTestNow());

/**
 * @param  array<int, array<string, mixed>>  $lines
 */
function figuresSale(string $localDate, array $lines, float $discount = 0, ?string $recordedAt = null): Selling
{
    $utc = fn (string $moment): string => Carbon::parse($moment, 'Asia/Jakarta')->utc()->format('Y-m-d H:i:s');
    $selling = Selling::create([
        'date' => $utc($localDate),
        'created_at' => $utc($recordedAt ?? $localDate),
        'payed_money' => 0,
        'money_changes' => 0,
        'total_price' => array_sum(array_column($lines, 'price')),
        'total_cost' => array_sum(array_column($lines, 'cost')),
        'total_discount_per_item' => array_sum(array_column($lines, 'discount_price')),
        'discount_price' => $discount,
        'total_qty' => count($lines),
    ]);

    foreach ($lines as $line) {
        $selling->sellingDetails()->create(array_merge([
            'product_id' => test()->product->id,
            'qty' => 1,
            'cost' => 0,
            'discount_price' => 0,
        ], $line));
    }

    return $selling;
}

/**
 * @return array<string, string>
 */
function figuresDay(string $day): array
{
    return [
        'start_date' => $day,
        'end_date' => $day,
    ];
}

function figuresPurchase(array $attributes = []): Purchasing
{
    return Purchasing::create(array_merge([
        'user_id' => auth()->id(),
        'supplier_id' => Supplier::create(['name' => 'Supplier'])->id,
        'payment_method_id' => PaymentMethod::firstOrFail()->id,
        'number' => 'PO-1',
        'date' => '2026-12-26',
        'due_date' => '2026-12-26',
        'total_initial_price' => 0,
        'total_selling_price' => 0,
        'status' => 'approved',
    ], $attributes));
}

test('a day has the same sales in the dashboard and in every report', function () {
    figuresSale('2026-12-25 23:50:00', [['price' => 10000]], recordedAt: '2026-12-26 00:10:00');
    figuresSale('2026-12-25 23:59:59', [['price' => 5000]]);
    figuresSale('2026-12-26 00:00:00', [['price' => 20000]]);
    figuresSale('2026-12-26 09:00:00', [['price' => 40000]]);

    $expected = [
        '2026-12-24' => [0, 0],
        '2026-12-25' => [15000, 2],
        '2026-12-26' => [60000, 2],
    ];

    foreach ($expected as $day => [$revenue, $sales]) {
        $start = Carbon::parse($day, 'Asia/Jakarta');
        $dashboard = new DashboardService;

        expect($dashboard->revenue($start, $start->copy()->addDay()))->toBe((float) $revenue)
            ->and($dashboard->revenue($start, $start->copy()->endOfDay()))->toBe((float) $revenue)
            ->and($dashboard->sales($start, $start->copy()->addDay()))->toBe($sales);

        foreach ([SellingReportService::class, ProductReportService::class, CashierReportService::class] as $service) {
            expect((new $service)->generate(figuresDay($day))['footer']['total_net'])
                ->toBe(number_format($revenue), "$service on $day");
        }
    }

    $this->getJson('/api/transaction/dashboard/total-revenue')
        ->assertOk()
        ->assertJsonPath('data.total_revenue', 60000)
        ->assertJsonPath('data.total_previous_revenue', 15000);

    Livewire::test(SellingOverview::class)->assertSeeInOrder([
        '60K',
        __('Sales today'),
        '2',
    ]);
    Livewire::test(ListSellings::class)
        ->filterTable('date', figuresDay('2026-12-25'))
        ->assertCountTableRecords(2);
});

test('the sales and discounts of today follow the local day before seven in the morning', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-26 03:00:00', 'Asia/Jakarta')->utc());
    figuresSale('2026-12-25 12:00:00', [['price' => 9000]], 3000);
    figuresSale('2026-12-26 02:00:00', [['price' => 50000]], 7000);

    Livewire::test(SellingOverview::class)->assertSeeInOrder([
        '43K',
        __('Sales today'),
        '1',
        __('Discount today'),
        '7K',
    ]);
    expect(Livewire::test(TodaysBestSellingProduct::class)->instance()->getTableRecords()->first()->total_qty)
        ->toEqual(1);
});

test('a report without dates covers the local day only', function (string $service) {
    Carbon::setTestNow(Carbon::parse('2026-12-26 03:00:00', 'Asia/Jakarta')->utc());
    figuresSale('2026-12-25 12:00:00', [['price' => 9000]]);
    figuresSale('2026-12-26 02:00:00', [['price' => 50000]]);

    $report = (new $service)->generate([]);

    expect($report['footer']['total_net'])->toBe('50,000')
        ->and($report['header']['start_date'])->toBe('26 December 2026')
        ->and($report['header']['end_date'])->toBe('26 December 2026');
})->with([
    SellingReportService::class,
    ProductReportService::class,
    CashierReportService::class,
]);

test('the product report splits the sale discount over its lines by their value', function () {
    $tea = Product::factory()->create(['name' => 'Teh']);
    figuresSale('2026-12-26 09:00:00', [
        [
            'price' => 80000,
            'discount_price' => 5000,
        ],
        [
            'product_id' => $tea->id,
            'price' => 25000,
        ],
    ], 10000);

    $report = (new ProductReportService)->generate(figuresDay('2026-12-26'));

    expect(array_column($report['reports'], 'total_after_discount', 'name'))->toBe([
        'Kopi' => '67,500',
        'Teh' => '22,500',
    ])
        ->and($report['footer']['total_discount'])->toBe('10,000')
        ->and($report['footer']['total_net'])->toBe('90,000');
});

test('the product report keeps a sale discount on lines worth nothing', function () {
    figuresSale('2026-12-26 09:00:00', [
        ['price' => 0],
        ['price' => 0],
        ['price' => 0],
    ], -100000);

    expect((new ProductReportService)->generate(figuresDay('2026-12-26'))['footer']['total_net'])->toBe('100,000');
});

test('the grand total after discount of the selling report includes the sale discount', function () {
    figuresSale('2026-12-26 09:00:00', [['price' => 97531]], 10000);

    $html = view('reports.partials.selling-data', (new SellingReportService)->generate(figuresDay('2026-12-26')))->render();

    expect(substr_count($html, '87,531'))->toBeGreaterThan(1);
});

test('the cashier report shows when the sale was made on a 24 hour clock', function () {
    figuresSale('2026-12-25 14:05:00', [['price' => 1000]], recordedAt: '2026-12-26 08:00:00');

    expect((new CashierReportService)->generate(figuresDay('2026-12-25'))['reports'][0]['created_at'])
        ->toBe('25 December 2026 14:05');
});

test('a line with quantity zero does not break a report', function () {
    $selling = figuresSale('2026-12-26 09:00:00', [
        [
            'price' => 12000,
            'qty' => 0,
        ],
    ]);

    expect((new CashierReportService)->generate(figuresDay('2026-12-26'))['footer']['total_net'])->toBe('12,000')
        ->and($selling->sellingDetails()->first()->price_per_unit)->toEqual(12000);
});

test('a deleted product stays in the reports and on the sale', function () {
    $selling = figuresSale('2026-12-26 09:00:00', [['price' => 12000]]);
    $this->product->delete();

    expect((new SellingReportService)->generate(figuresDay('2026-12-26'))['reports'][0]['name'])->toBe('Kopi')
        ->and((new CashierReportService)->generate(figuresDay('2026-12-26'))['reports'][0]['transaction']['items'][0]['product'])->toBe('Kopi');

    $this->get("/member/sellings/{$selling->id}")->assertOk()->assertSee('Kopi');
});

test('the purchasing report survives deleted rows and purchases without items', function () {
    $purchase = figuresPurchase();
    Stock::factory()->create([
        'product_id' => $this->product->id,
        'purchasing_id' => $purchase->id,
        'stock' => 4,
        'init_stock' => 10,
        'initial_price' => 5000,
        'selling_price' => 8000,
    ]);
    figuresPurchase(['number' => 'PO-2']);
    $purchase->supplier->delete();
    $this->product->delete();

    $report = (new PurchasingReportService)->generate(figuresDay('2026-12-26'));

    expect($report['reports'][0]['supplier'])->toBe('Supplier')
        ->and($report['reports'][0]['stocks'][0]['product_name'])->toBe('Kopi')
        ->and($report['footer']['grand_total_initial_price'])->toBe('50,000')
        ->and(view('reports.partials.purchasing-data', $report)->render())->toContain('Supplier');
});

test('the purchasing report covers the chosen days in every timezone', function (string $timezone) {
    Company::getCurrent()->update(['timezone' => $timezone]);
    foreach (['2026-12-24', '2026-12-25', '2026-12-26', '2026-12-27'] as $date) {
        figuresPurchase(['date' => $date]);
    }

    $report = (new PurchasingReportService)->generate([
        'start_date' => '2026-12-25',
        'end_date' => '2026-12-26',
    ]);

    expect(array_column($report['reports'], 'date'))->toBe([
        '2026-12-25',
        '2026-12-26',
    ])
        ->and($report['header']['start_date'])->toBe('25 December 2026')
        ->and($report['header']['end_date'])->toBe('26 December 2026');
})->with([
    'Asia/Jakarta',
    'America/New_York',
]);
