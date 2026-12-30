<?php

use App\Models\Company;
use App\Models\Tenants\Category;
use App\Models\Tenants\Product;
use App\Models\Tenants\Supplier;
use App\Models\Tenants\User;
use App\Services\Tenants\CashierReportService;
use App\Services\Tenants\ProductReportService;
use App\Services\Tenants\PurchasingReportService;
use App\Services\Tenants\SellingReportService;
use Illuminate\Support\Facades\DB;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

require_once __DIR__.'/../MobileApp/Purchasing/helpers.php';

uses(RefreshDatabaseWithTenant::class);

function rangeLaneSale(string $code, string $utcDate, Product $product): void
{
    $id = DB::table('sellings')->insertGetId([
        'company_id' => Company::currentId(),
        'date' => $utcDate,
        'code' => $code,
        'payed_money' => 10000,
        'money_changes' => 0,
        'total_price' => 10000,
        'total_qty' => 1,
        'total_cost' => 5000,
        'is_paid' => true,
        'created_at' => $utcDate,
        'updated_at' => $utcDate,
    ]);

    DB::table('selling_details')->insert([
        'company_id' => Company::currentId(),
        'selling_id' => $id,
        'product_id' => $product->id,
        'qty' => 1,
        'price' => 10000,
        'cost' => 5000,
        'discount_price' => 0,
        'created_at' => $utcDate,
        'updated_at' => $utcDate,
    ]);
}

beforeEach(function () {
    $owner = User::firstOrFail();
    $owner->profile()->updateOrCreate(['user_id' => $owner->id], ['timezone' => 'Asia/Jakarta']);
    actingAs($owner);

    $this->product = Product::factory()->create([
        'category_id' => Category::factory()->create()->id,
        'name' => 'Kopi Susu',
        'initial_price' => 5000,
        'selling_price' => 10000,
        'stock' => 100,
    ]);

    rangeLaneSale('SELL-BEFORE', '2026-03-07 16:00:00', $this->product);
    rangeLaneSale('SELL-FIRST', '2026-03-07 18:00:00', $this->product);
    rangeLaneSale('SELL-LAST', '2026-03-10 10:00:00', $this->product);
    rangeLaneSale('SELL-AFTER', '2026-03-10 18:00:00', $this->product);

    $this->range = [
        'start_date' => '2026-03-08',
        'end_date' => '2026-03-10',
    ];
});

test('the selling report includes the first and the last day of the window in the shop time zone', function () {
    $report = app(SellingReportService::class)->generate($this->range);

    expect(array_column($report['reports'], 'code'))->toEqualCanonicalizing([
        'SELL-FIRST',
        'SELL-LAST',
    ])
        ->and($report['header']['start_date'])->toBe('08 March 2026')
        ->and($report['header']['end_date'])->toBe('10 March 2026');
});

test('the cashier report includes the first and the last day of the window in the shop time zone', function () {
    $report = app(CashierReportService::class)->generate($this->range);

    expect(array_column($report['reports'], 'number'))->toEqualCanonicalizing([
        'SELL-FIRST',
        'SELL-LAST',
    ])
        ->and($report['header']['start_date'])->toBe('08 March 2026')
        ->and($report['header']['end_date'])->toBe('10 March 2026');
});

test('the product report counts the whole window and shows its real end date', function () {
    $report = app(ProductReportService::class)->generate($this->range);

    expect($report['reports'][0]['qty'])->toEqual(2)
        ->and($report['header']['start_date'])->toBe('08 March 2026')
        ->and($report['header']['end_date'])->toBe('10 March 2026');
});

test('the purchasing report includes purchases on the last day and shows its real end date', function () {
    $supplier = Supplier::create([
        'name' => 'Toko Beras',
        'phone_number' => '081111111111',
    ]);
    foreach ([
        '2026-03-07' => 'before',
        '2026-03-08' => 'first',
        '2026-03-10' => 'last',
        '2026-03-11' => 'after',
    ] as $date => $label) {
        purchasingLanePurchasing([
            'supplier' => $supplier,
            'date' => $date,
            'number' => 'PO-'.$label,
            'status' => 'approved',
        ]);
    }

    $report = app(PurchasingReportService::class)->generate($this->range);

    expect(array_column($report['reports'], 'date'))->toHaveCount(2)
        ->and($report['header']['start_date'])->toBe('08 March 2026')
        ->and($report['header']['end_date'])->toBe('10 March 2026');
});
