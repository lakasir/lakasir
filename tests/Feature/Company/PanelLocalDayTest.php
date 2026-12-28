<?php

use App\Filament\Tenant\Pages\POS;
use App\Filament\Tenant\Resources\CashDrawerResource\Pages\ListCashDrawers;
use App\Filament\Tenant\Resources\ProductResource\Pages\ViewProduct;
use App\Filament\Tenant\Resources\ProductResource\RelationManagers\SellingDetailsRelationManager;
use App\Filament\Tenant\Resources\PurchasingResource\Pages\CreatePurchasing;
use App\Filament\Tenant\Resources\StockOpnameResource\Pages\CreateStockOpname;
use App\Filament\Tenant\Resources\VoucherResource\Pages\ListVouchers;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\Member;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Receivable;
use App\Models\Tenants\Supplier;
use App\Models\Tenants\Voucher;
use App\Services\Tenants\PurchasingReportService;
use App\Services\Tenants\SellingService;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\postJson;

require_once __DIR__.'/../Livewire/Pos/helpers.php';

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-27 01:00', 'Asia/Jakarta')->utc());
    posActingAs();
});

afterEach(fn () => Carbon::setTestNow());

test('a purchase entered after midnight is in the report of that day', function () {
    $page = Livewire::test(CreatePurchasing::class);
    expect(substr((string) $page->get('data.date'), 0, 10))->toBe('2026-12-27');

    $page->fillForm([
        'supplier_id' => Supplier::create(['name' => 'Supplier'])->id,
        'payment_method_id' => PaymentMethod::firstOrFail()->id,
        'due_date' => '2027-01-03',
    ])->call('create')->assertHasNoFormErrors();
    Purchasing::sole()->update(['status' => 'approved']);

    expect((new PurchasingReportService)->generate([])['reports'])->toHaveCount(1);
});

test('a stock opname entered after midnight starts on that day', function () {
    expect(substr((string) Livewire::test(CreateStockOpname::class)->get('data.date'), 0, 10))->toBe('2026-12-27');
});

test('the due date of a credit sale counts from the local day', function () {
    $page = Livewire::test(POS::class)->call('addProduct', posProduct()->id)->call('startPayment');

    expect($page->get('paymentDueDate'))->toBe('2027-01-10');
});

test('the cash drawer list filters by the local day a shift was opened', function () {
    $open = function (string $moment): CashDrawer {
        $drawer = CashDrawer::create([
            'cash' => 0,
            'opened_by' => auth()->id(),
        ]);
        $drawer->forceFill(['created_at' => Carbon::parse($moment, 'Asia/Jakarta')->utc()])->save();

        return $drawer;
    };
    $before = $open('2026-12-26 23:59:59');
    $night = $open('2026-12-27 00:30');
    $evening = $open('2026-12-27 23:30');
    $after = $open('2026-12-28 00:00');

    Livewire::test(ListCashDrawers::class)
        ->filterTable('created_at', [
            'from' => '2026-12-27',
            'until' => '2026-12-27',
        ])
        ->assertCanSeeTableRecords([
            $night,
            $evening,
        ])
        ->assertCanNotSeeTableRecords([
            $before,
            $after,
        ]);
});

test('a voucher is marked expired only after its last local day', function (string $expired, string $color) {
    Carbon::setTestNow(Carbon::parse('2026-12-27 10:00', 'Asia/Jakarta')->utc());
    Voucher::factory()->create(['expired' => $expired]);
    $column = Livewire::test(ListVouchers::class)->instance()->getTable()->getColumn('expired');

    expect($column->getIconColor($expired))->toBe($color);
})->with([
    'last day' => [
        '2026-12-27',
        'success',
    ],
    'day after' => [
        '2026-12-26',
        'danger',
    ],
]);

test('the sales of a product show the local time', function () {
    $product = posProduct();
    app(SellingService::class)->checkout([
        'friend_price' => false,
        'payment_method_id' => PaymentMethod::firstOrFail()->id,
        'payed_money' => 20000,
        'products' => [
            [
                'product_id' => $product->id,
                'qty' => 1,
            ],
        ],
    ]);

    Livewire::test(SellingDetailsRelationManager::class, [
        'ownerRecord' => $product,
        'pageClass' => ViewProduct::class,
    ])->assertSee('Dec 27, 2026 01:00:00');
});

test('the down payment of a credit sale is dated on the local day', function () {
    $credit = PaymentMethod::create([
        'name' => 'Credit',
        'is_credit' => true,
        'is_cash' => false,
        'is_debit' => false,
        'is_wallet' => false,
    ]);

    postJson('/api/transaction/selling', [
        'friend_price' => false,
        'payment_method_id' => $credit->id,
        'member_id' => Member::factory()->create()->id,
        'due_date' => '2027-01-10',
        'payed_money' => 5000,
        'products' => [
            [
                'product_id' => posProduct()->id,
                'qty' => 1,
            ],
        ],
    ])->assertOk();

    $receivable = Receivable::sole();
    expect(substr((string) $receivable->receivablePayments()->sole()->date, 0, 10))->toBe('2026-12-27')
        ->and(substr((string) $receivable->last_billing_date, 0, 10))->toBe('2026-12-27');
});

test('stock without a date is entered on the local day', function () {
    $product = posProduct();
    postJson("/api/master/product/{$product->id}/stock", ['stock' => 5])->assertOk();

    expect($product->stocks()->pluck('date')->map(fn ($date): string => substr((string) $date, 0, 10))->all())->toBe([
        '2026-12-27',
        '2026-12-27',
    ]);
});
