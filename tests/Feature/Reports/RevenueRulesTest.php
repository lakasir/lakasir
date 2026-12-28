<?php

use App\Features\TotalRevenueInSellingTable;
use App\Filament\Tenant\Resources\SellingResource\Pages\ListSellings;
use App\Filament\Tenant\Resources\SellingResource\Widgets\SellingOverview;
use App\Filament\Tenant\Widgets\TodaysBestSellingProduct;
use App\Models\Company;
use App\Models\Tenants\Member;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Product;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Receivable;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Supplier;
use App\Models\Tenants\User;
use App\Services\Tenants\CashierReportService;
use App\Services\Tenants\DashboardService;
use App\Services\Tenants\PurchasingReportService;
use App\Services\Tenants\ReceivablePaymentService;
use App\Services\Tenants\SellingReportService;
use App\Services\Tenants\SellingService;
use Filament\Facades\Filament;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    actingAs(User::firstOrFail());
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
});

function taxedSale(string $code): Selling
{
    $selling = Selling::create([
        'date' => now(),
        'payed_money' => 105000,
        'money_changes' => 0,
        'total_price' => 110000,
        'tax_price' => 10000,
        'discount_price' => 5000,
        'total_discount_per_item' => 2000,
        'total_qty' => 1,
    ]);
    $selling->forceFill(['code' => $code])->save();

    return $selling;
}

test('the total revenue of the sales list is without tax and follows the filters', function () {
    Feature::activate(TotalRevenueInSellingTable::class);
    taxedSale('AAA');
    taxedSale('BBB');

    Livewire::test(ListSellings::class)
        ->assertSee(__('Total revenue'))
        ->assertSee('186,000')
        ->searchTable('AAA')
        ->assertSee('93,000')
        ->assertDontSee('186,000');

    expect(__('Total revenue'))->toBe('Total revenue (without tax)')
        ->and(__('Today total revenue'))->toBe('Today total revenue (without tax)')
        ->and(__('Total revenue', locale: 'id'))->toContain('tanpa pajak');
});

test('a credit sale is revenue when it is sold and its debt is shown apart', function () {
    $credit = PaymentMethod::create([
        'name' => 'Credit',
        'is_credit' => true,
        'is_cash' => false,
        'is_debit' => false,
        'is_wallet' => false,
    ]);
    app(SellingService::class)->checkout([
        'friend_price' => false,
        'payment_method_id' => $credit->id,
        'member_id' => Member::factory()->create()->id,
        'due_date' => now()->addWeek()->toDateString(),
        'payed_money' => 0,
        'products' => [
            [
                'product_id' => Product::factory()->create([
                    'initial_price' => 20000,
                    'selling_price' => 50000,
                    'stock' => 5,
                ])->id,
                'qty' => 1,
            ],
        ],
    ]);
    app(ReceivablePaymentService::class)->create(Receivable::sole(), [
        'payment_method_id' => PaymentMethod::where('is_cash', true)->firstOrFail()->id,
        'amount' => 15000,
        'date' => now()->toDateString(),
    ]);
    $day = now('Asia/Jakarta')->startOfDay();
    $dashboard = app(DashboardService::class);

    expect($dashboard->revenue($day, $day->copy()->addDay()))->toEqual(50000)
        ->and($dashboard->unpaid($day, $day->copy()->addDay()))->toEqual(35000)
        ->and($dashboard->unpaid($day->copy()->subDay(), $day))->toEqual(0)
        ->and((new SellingReportService)->generate([])['footer']['total_net'])->toBe('50,000')
        ->and((new SellingReportService)->generate([])['footer']['total_unpaid'])->toBe('35,000')
        ->and((new CashierReportService)->generate([])['footer']['total_unpaid'])->toBe('35,000');

    foreach ([
        'selling' => new SellingReportService,
        'cashier' => new CashierReportService,
    ] as $type => $service) {
        expect(view("reports.partials.{$type}-data", $service->generate([]))->render())
            ->toContain('Unpaid credit sales (with tax)')->toContain('35,000');
    }

    getJson('/api/transaction/dashboard/total-revenue')
        ->assertJsonPath('data.total_revenue', 50000)
        ->assertJsonPath('data.total_unpaid', 35000);
    Livewire::test(SellingOverview::class)->assertSeeInOrder([
        'Unpaid credit sales today (with tax)',
        '35K',
    ]);
});

test('the purchasing report counts approved purchases only', function () {
    foreach ([
        'pending',
        'reviewing',
        'approved',
    ] as $status) {
        Purchasing::create([
            'supplier_id' => Supplier::create(['name' => $status])->id,
            'payment_method_id' => PaymentMethod::firstOrFail()->id,
            'number' => 'PO-'.$status,
            'date' => now('Asia/Jakarta')->toDateString(),
            'due_date' => now('Asia/Jakarta')->toDateString(),
            'total_initial_price' => 0,
            'total_selling_price' => 0,
            'status' => $status,
        ]);
    }

    expect(array_column((new PurchasingReportService)->generate([])['reports'], 'supplier'))->toBe(['approved']);
});

test('the best sellers need read sales overview', function () {
    $staff = User::factory()->create();
    $staff->companies()->attach(Company::currentId(), ['is_owner' => false]);
    actingAs($staff);
    expect(TodaysBestSellingProduct::canView())->toBeFalse();
    $this->get('/member')->assertOk()->assertDontSeeLivewire(TodaysBestSellingProduct::class);

    $staff->givePermissionTo('read sales overview');
    actingAs($staff->fresh());
    expect(TodaysBestSellingProduct::canView())->toBeTrue();
    $this->get('/member')->assertOk()->assertSeeLivewire(TodaysBestSellingProduct::class);
});
