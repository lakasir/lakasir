<?php

use App\Constants\StockOpnameStatus;
use App\Features\Member as MemberFeature;
use App\Features\PaymentMethod as PaymentMethodFeature;
use App\Features\Permission as PermissionFeature;
use App\Features\ProductStock;
use App\Features\Purchasing as PurchasingFeature;
use App\Features\Receivable as ReceivableFeature;
use App\Features\Role as RoleFeature;
use App\Features\StockOpname as StockOpnameFeature;
use App\Features\Supplier as SupplierFeature;
use App\Features\User as UserFeature;
use App\Features\Voucher as VoucherFeature;
use App\Livewire\App\CashDrawers\Index as CashDrawerIndex;
use App\Livewire\App\Categories\Index as CategoryIndex;
use App\Livewire\App\Companies\Index as CompanyIndex;
use App\Livewire\App\Members\Index as MemberIndex;
use App\Livewire\App\PaymentMethods\Index as PaymentMethodIndex;
use App\Livewire\App\Permissions\Index as PermissionIndex;
use App\Livewire\App\Pos\History;
use App\Livewire\App\Products\Index as ProductIndex;
use App\Livewire\App\Purchasings\Index as PurchasingIndex;
use App\Livewire\App\Receivables\Index as ReceivableIndex;
use App\Livewire\App\Roles\Index as RoleIndex;
use App\Livewire\App\Sellings\Index as SellingIndex;
use App\Livewire\App\StockOpnames\Index as StockOpnameIndex;
use App\Livewire\App\Suppliers\Index as SupplierIndex;
use App\Livewire\App\Tables\Index as TableIndex;
use App\Livewire\App\Users\Index as UserIndex;
use App\Livewire\App\Vouchers\Index as VoucherIndex;
use App\Models\Company;
use App\Models\Tenants\Category;
use App\Models\Tenants\Member;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Product;
use App\Models\Tenants\Role;
use App\Models\Tenants\StockOpname;
use App\Models\Tenants\Supplier;
use App\Models\Tenants\Table;
use App\Models\Tenants\User;
use App\Models\Tenants\Voucher;
use Illuminate\Support\Carbon;
use Laravel\Pennant\Feature;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/../Sales/helpers.php';
require_once __DIR__.'/../Purchasing/helpers.php';
require_once __DIR__.'/../Pos/helpers.php';

uses(RefreshDatabaseWithTenant::class);

function urlFilterRows(Testable $component, string $column): array
{
    return $component->instance()->rows->pluck($column)->all();
}

function urlFilterMethod(string $name, array $flags = []): PaymentMethod
{
    return PaymentMethod::create(array_merge([
        'name' => $name,
        'is_cash' => false,
        'is_debit' => false,
        'is_credit' => false,
        'is_wallet' => false,
        'is_qris' => false,
    ], $flags));
}

function urlFilterVouchers(): void
{
    $base = [
        'nominal' => 10,
        'kuota' => 5,
        'minimal_buying' => 0,
        'start_date' => today()->subDay(),
        'expired' => today()->addDays(5),
    ];
    Voucher::create($base + [
        'name' => 'Promo Persen',
        'code' => 'PERSEN',
        'type' => 'percentage',
    ]);
    Voucher::create($base + [
        'name' => 'Promo Potong',
        'code' => 'POTONG',
        'type' => 'flat',
    ]);
}

test('the vouchers page applies the filter from the query string and survives a reload', function () {
    Feature::activate(VoucherFeature::class);
    actingAs(User::firstOrFail());
    urlFilterVouchers();

    get(route('app.vouchers.index', ['f' => ['type' => 'percentage']]))
        ->assertOk()
        ->assertSee('Promo Persen')->assertDontSee('Promo Potong')
        ->assertSee('data-test="filter-chip-type"', false);
});

test('vouchers read the filter and the search from the URL', function () {
    Feature::activate(VoucherFeature::class);
    actingAs(User::firstOrFail());
    urlFilterVouchers();

    $component = Livewire::withQueryParams(['f' => ['type' => 'flat']])->test(VoucherIndex::class)
        ->assertSet('filters.type', 'flat');

    expect(urlFilterRows($component, 'name'))->toBe(['Promo Potong']);

    $component = Livewire::withQueryParams(['q' => 'Persen'])->test(VoucherIndex::class);
    expect(urlFilterRows($component, 'name'))->toBe(['Promo Persen']);
});

test('clearing a chip or resetting drops the filter, so the URL is cleaned up too', function () {
    Feature::activate(VoucherFeature::class);
    actingAs(User::firstOrFail());
    urlFilterVouchers();

    Livewire::withQueryParams(['f' => ['type' => 'flat', 'active' => '1', 'status' => 'active']])->test(VoucherIndex::class)
        ->call('clearFilter', 'type')
        ->assertSet('filters', [
            'active' => '1',
            'status' => 'active',
        ])
        ->set('filters.active', null)
        ->assertSet('filters', ['status' => 'active'])
        ->set('filters.status', null)
        ->assertSet('filters', []);
});

test('products read the category filter from the URL', function () {
    Feature::activate(ProductStock::class);
    actingAs(User::firstOrFail());
    $food = Category::factory()->create(['name' => 'Makanan']);
    $drink = Category::factory()->create(['name' => 'Minuman']);
    Product::factory()->create([
        'name' => 'Nasi Uduk',
        'category_id' => $food->id,
    ]);
    Product::factory()->create([
        'name' => 'Teh Manis',
        'category_id' => $drink->id,
    ]);

    $component = Livewire::withQueryParams(['f' => ['category_id' => (string) $drink->id]])->test(ProductIndex::class);

    expect(urlFilterRows($component, 'name'))->toBe(['Teh Manis']);
});

test('sellings read the channel filter from the URL', function () {
    actingAs(User::firstOrFail());
    salesLaneSelling([
        'code' => 'SELLGOFOOD1',
        'channel' => 'gofood',
    ]);
    salesLaneSelling([
        'code' => 'SELLDIRECT1',
        'channel' => 'direct',
    ]);

    $component = Livewire::withQueryParams(['f' => ['channel' => 'gofood']])->test(SellingIndex::class);

    expect(urlFilterRows($component, 'code'))->toBe(['SELLGOFOOD1']);
});

test('cash drawers read the still open filter from the URL', function () {
    actingAs(User::firstOrFail());
    $open = salesLaneDrawer();
    $closed = salesLaneDrawer([
        'closed_by' => User::firstOrFail()->id,
        'closed_at' => now(),
        'counted_cash' => 100000,
    ]);

    $component = Livewire::withQueryParams(['f' => ['open' => '0']])->test(CashDrawerIndex::class);

    expect(urlFilterRows($component, 'id'))->toBe([$closed->id])->not->toContain($open->id);
});

test('purchasings read the payment status filter from the URL', function () {
    Feature::activate(PurchasingFeature::class);
    Feature::activate(SupplierFeature::class);
    actingAs(purchasingLaneOwner());
    purchasingLanePurchasing([
        'number' => 'PO-PAID',
        'payment_status' => true,
    ]);
    purchasingLanePurchasing([
        'number' => 'PO-UNPAID',
        'payment_status' => false,
    ]);

    $component = Livewire::withQueryParams(['f' => ['payment_status' => '0']])->test(PurchasingIndex::class);

    expect(urlFilterRows($component, 'number'))->toBe(['PO-UNPAID']);
});

test('receivables read the member filter from the URL', function () {
    Feature::activate(ReceivableFeature::class);
    actingAs(purchasingLaneOwner());
    $budi = purchasingLaneReceivable([], 'Budi Piutang');
    $siti = purchasingLaneReceivable([], 'Siti Piutang');

    $component = Livewire::withQueryParams(['f' => ['member_id' => (string) $siti->member_id]])->test(ReceivableIndex::class);

    expect(urlFilterRows($component, 'id'))->toBe([$siti->id])->not->toContain($budi->id);
});

test('suppliers read the trashed filter from the URL', function () {
    Feature::activate(SupplierFeature::class);
    actingAs(User::firstOrFail());
    Supplier::create(['name' => 'Toko Aktif']);
    Supplier::create(['name' => 'Toko Hapus'])->delete();

    $component = Livewire::withQueryParams(['f' => ['trashed' => 'only']])->test(SupplierIndex::class);

    expect(urlFilterRows($component, 'name'))->toBe(['Toko Hapus']);
});

test('payment methods read a flag filter from the URL', function () {
    Feature::activate(PaymentMethodFeature::class);
    actingAs(User::firstOrFail());
    urlFilterMethod('Dompet Digital', ['is_wallet' => true]);
    urlFilterMethod('Kartu Debit', ['is_debit' => true]);

    $component = Livewire::withQueryParams(['f' => ['is_wallet' => '1']])->test(PaymentMethodIndex::class);

    expect(urlFilterRows($component, 'name'))->toBe(['Dompet Digital']);
});

test('stock opnames read the status tab from the URL', function () {
    Feature::activate(StockOpnameFeature::class);
    actingAs(User::firstOrFail());
    $base = [
        'pic' => 'Owner',
        'date' => now()->toDateString(),
    ];
    StockOpname::create($base + [
        'number' => 'SO-PENDING',
        'status' => StockOpnameStatus::pending,
    ]);
    StockOpname::create($base + [
        'number' => 'SO-REVIEW',
        'status' => StockOpnameStatus::reviewing,
    ]);

    $component = Livewire::withQueryParams(['f' => ['status' => StockOpnameStatus::reviewing]])->test(StockOpnameIndex::class);

    expect(urlFilterRows($component, 'number'))->toBe(['SO-REVIEW']);
});

test('users read the trashed filter from the URL', function () {
    Feature::activate(UserFeature::class);
    actingAs(User::firstOrFail());
    $gone = salesLaneUser('pergi@toko.test');
    salesLaneUser('tetap@toko.test');
    $gone->delete();

    $component = Livewire::withQueryParams(['f' => ['trashed' => 'only']])->test(UserIndex::class);

    expect(urlFilterRows($component, 'email'))->toBe(['pergi@toko.test']);
});

test('permissions read the guard filter from the URL', function () {
    Feature::activate(PermissionFeature::class);
    actingAs(User::firstOrFail());

    $component = Livewire::withQueryParams(['f' => ['guard' => 'sanctum']])->test(PermissionIndex::class);

    expect(array_unique(urlFilterRows($component, 'guard_name')))->toBe(['sanctum']);
});

test('the POS history reads the chosen day from the URL', function () {
    posLaneActingAs();
    salesLaneSelling([
        'code' => 'SELLPAST01',
        'date' => Carbon::parse('2026-01-15 05:00:00', 'UTC'),
    ]);
    salesLaneSelling(['code' => 'SELLTODAY1']);

    $component = Livewire::withQueryParams(['f' => ['range' => 'date', 'date' => '2026-01-15']])->test(History::class)
        ->assertSet('filters.range', 'date');

    expect(urlFilterRows($component, 'code'))->toBe(['SELLPAST01']);
});

test('lists without a filter sheet read the search from the URL', function (string $component, Closure $seed, string $column, string $term, string $expected) {
    Feature::activate(MemberFeature::class);
    Feature::activate(RoleFeature::class);
    actingAs(User::firstOrFail());
    $seed();

    $list = Livewire::withQueryParams(['q' => $term])->test($component)->assertSet('search', $term);

    expect(urlFilterRows($list, $column))->toBe([$expected]);
})->with([
    'categories' => [CategoryIndex::class, function () {
        Category::factory()->create(['name' => 'Kategori Kopi']);
        Category::factory()->create(['name' => 'Kategori Teh']);
    }, 'name', 'Kopi', 'Kategori Kopi'],
    'members' => [MemberIndex::class, function () {
        Member::factory()->create(['name' => 'Anggota Budi']);
        Member::factory()->create(['name' => 'Anggota Siti']);
    }, 'name', 'Siti', 'Anggota Siti'],
    'tables' => [TableIndex::class, function () {
        Table::create(['number' => 'Meja Teras']);
        Table::create(['number' => 'Meja Dalam']);
    }, 'number', 'Teras', 'Meja Teras'],
    'roles' => [RoleIndex::class, function () {
        Role::create([
            'name' => 'gudang-url',
            'guard_name' => 'web',
        ]);
    }, 'name', 'gudang-url', 'gudang-url'],
    'companies' => [CompanyIndex::class, function () {
        $current = Company::getCurrent();
        $branch = Company::create([
            'name' => 'Cabang Url',
            'enabled' => true,
        ]);
        User::firstOrFail()->companies()->syncWithoutDetaching([$branch->id => ['is_owner' => true]]);
        $current->makeCurrent();
    }, 'name', 'Cabang Url', 'Cabang Url'],
]);
