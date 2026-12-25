<?php

use App\Features\PaymentMethod as PaymentMethodFeature;
use App\Features\ProductStock;
use App\Features\Purchasing as PurchasingFeature;
use App\Features\Receivable as ReceivableFeature;
use App\Features\Supplier as SupplierFeature;
use App\Features\Voucher as VoucherFeature;
use App\Livewire\App\CashDrawers\Index as CashDrawerIndex;
use App\Livewire\App\PaymentMethods\Index as PaymentMethodIndex;
use App\Livewire\App\Products\Index as ProductIndex;
use App\Livewire\App\Purchasings\Index as PurchasingIndex;
use App\Livewire\App\Receivables\Index as ReceivableIndex;
use App\Livewire\App\Sellings\Index as SellingIndex;
use App\Livewire\App\Vouchers\Index as VoucherIndex;
use App\Models\Tenants\Category;
use App\Models\Tenants\Member;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Product;
use App\Models\Tenants\Supplier;
use App\Models\Tenants\User;
use App\Models\Tenants\Voucher;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

require_once __DIR__.'/../Sales/helpers.php';
require_once __DIR__.'/../Purchasing/helpers.php';

uses(RefreshDatabaseWithTenant::class);

function filtersLaneMethod(string $name, array $flags = []): PaymentMethod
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

test('products filter by category, non stock and expired, with removable chips', function () {
    Feature::activate(ProductStock::class);
    actingAs(User::firstOrFail());
    $food = Category::factory()->create(['name' => 'Makanan']);
    $drink = Category::factory()->create(['name' => 'Minuman']);
    $rice = Product::factory()->create([
        'name' => 'Nasi Uduk',
        'category_id' => $food->id,
        'is_non_stock' => false,
        'stock' => 5,
    ]);
    Product::factory()->create([
        'name' => 'Teh Manis',
        'category_id' => $drink->id,
        'is_non_stock' => true,
    ]);
    $rice->stocks()->update(['expired' => now()->addDays(3)->toDateString()]);

    Livewire::test(ProductIndex::class)
        ->set('filters.category_id', (string) $drink->id)
        ->assertSee('Teh Manis')->assertDontSee('Nasi Uduk')
        ->assertSee(__('Category').': Minuman')
        ->call('clearFilter', 'category_id')
        ->assertSee('Nasi Uduk')
        ->set('filters.is_non_stock', '1')
        ->assertSee('Teh Manis')->assertDontSee('Nasi Uduk')
        ->set('filters.is_non_stock', '0')
        ->assertSee('Nasi Uduk')->assertDontSee('Teh Manis')
        ->call('resetFilters')
        ->assertSet('filters', [])
        ->set('filters.expired', '1')
        ->assertSee('Nasi Uduk')->assertDontSee('Teh Manis')
        ->set('filters.expired', '0')
        ->assertSee('Teh Manis')->assertDontSee('Nasi Uduk');
});

test('sellings filter by channel, member and payment method', function () {
    actingAs(User::firstOrFail());
    $member = Member::factory()->create(['name' => 'Pelanggan Setia']);
    $qris = filtersLaneMethod('QRIS Toko', ['is_qris' => true]);
    salesLaneSelling([
        'code' => 'SELLGOFOOD1',
        'channel' => 'gofood',
        'member_id' => null,
    ]);
    salesLaneSelling([
        'code' => 'SELLMEMBER1',
        'channel' => 'direct',
        'member_id' => $member->id,
    ]);
    salesLaneSelling([
        'code' => 'SELLQRIS001',
        'channel' => 'direct',
        'member_id' => null,
        'payment_method_id' => $qris->id,
    ]);

    Livewire::test(SellingIndex::class)
        ->set('filters.channel', 'gofood')
        ->assertSee('SELLGOFOOD1')->assertDontSee('SELLMEMBER1')->assertDontSee('SELLQRIS001')
        ->assertSee('data-test="filter-chip-channel"', false)
        ->call('clearFilter', 'channel')
        ->set('filters.member_id', $member->id)
        ->assertSee('SELLMEMBER1')->assertDontSee('SELLGOFOOD1')->assertDontSee('SELLQRIS001')
        ->call('resetFilters')
        ->set('filters.payment_method_id', $qris->id)
        ->assertSee('SELLQRIS001')->assertDontSee('SELLGOFOOD1')->assertDontSee('SELLMEMBER1');
});

test('purchasings filter by payment status, supplier and payment method', function () {
    Feature::activate(PurchasingFeature::class);
    Feature::activate(SupplierFeature::class);
    actingAs(purchasingLaneOwner());
    $rice = Supplier::create([
        'name' => 'Toko Beras',
        'phone_number' => '081111111111',
    ]);
    $sugar = Supplier::create([
        'name' => 'Toko Gula',
        'phone_number' => '081111111112',
    ]);
    $transfer = filtersLaneMethod('Transfer Bank', ['is_debit' => true]);
    purchasingLanePurchasing([
        'supplier' => $rice,
        'number' => 'PO-PAID',
        'payment_status' => true,
    ]);
    purchasingLanePurchasing([
        'supplier' => $sugar,
        'number' => 'PO-UNPAID',
        'payment_status' => false,
        'payment_method_id' => $transfer->id,
    ]);

    Livewire::test(PurchasingIndex::class)
        ->set('filters.payment_status', '1')
        ->assertSee('PO-PAID')->assertDontSee('PO-UNPAID')
        ->set('filters.payment_status', '0')
        ->assertSee('PO-UNPAID')->assertDontSee('PO-PAID')
        ->call('clearFilter', 'payment_status')
        ->set('filters.supplier_id', $rice->id)
        ->assertSee('PO-PAID')->assertDontSee('PO-UNPAID')
        ->call('resetFilters')
        ->set('filters.payment_method_id', $transfer->id)
        ->assertSee('PO-UNPAID')->assertDontSee('PO-PAID');
});

test('receivables filter by member and due date window', function () {
    Feature::activate(ReceivableFeature::class);
    actingAs(purchasingLaneOwner());
    $soon = purchasingLaneReceivable(['due_date' => now()->addDays(2)->toDateString()], 'Budi Segera');
    $later = purchasingLaneReceivable(['due_date' => now()->addMonth()->toDateString()], 'Siti Nanti');
    $row = fn ($receivable) => 'data-test="receivable-'.$receivable->id.'"';

    Livewire::test(ReceivableIndex::class)
        ->set('filters.member_id', $soon->member_id)
        ->assertSee($row($soon), false)->assertDontSee($row($later), false)
        ->assertSee(__('Member').': Budi Segera')
        ->call('clearFilter', 'member_id')
        ->set('filters.due_from', now()->addWeek()->toDateString())
        ->assertSee($row($later), false)->assertDontSee($row($soon), false)
        ->call('resetFilters')
        ->set('filters.due_until', now()->addWeek()->toDateString())
        ->assertSee($row($soon), false)->assertDontSee($row($later), false);
});

test('vouchers filter by type, active, expired and period', function () {
    Feature::activate(VoucherFeature::class);
    actingAs(User::firstOrFail());
    $base = [
        'nominal' => 10,
        'kuota' => 5,
        'minimal_buying' => 0,
    ];
    Voucher::create($base + [
        'name' => 'Promo Jalan',
        'code' => 'JALAN',
        'type' => 'percentage',
        'start_date' => today()->subDay(),
        'expired' => today()->addDays(5),
    ]);
    Voucher::create($base + [
        'name' => 'Promo Lewat',
        'code' => 'LEWAT',
        'type' => 'flat',
        'start_date' => today()->subMonth(),
        'expired' => today()->subDays(3),
    ]);
    Voucher::create($base + [
        'name' => 'Promo Nanti',
        'code' => 'NANTI',
        'type' => 'flat',
        'start_date' => today()->addMonth(),
        'expired' => today()->addMonths(2),
    ]);

    Livewire::test(VoucherIndex::class)
        ->set('filters.type', 'percentage')
        ->assertSee('Promo Jalan')->assertDontSee('Promo Lewat')->assertDontSee('Promo Nanti')
        ->call('clearFilter', 'type')
        ->set('filters.active', '1')
        ->assertSee('Promo Jalan')->assertDontSee('Promo Lewat')->assertDontSee('Promo Nanti')
        ->set('filters.active', '0')
        ->assertSee('Promo Lewat')->assertSee('Promo Nanti')->assertDontSee('Promo Jalan')
        ->call('resetFilters')
        ->set('filters.expired', '1')
        ->assertSee('Promo Lewat')->assertDontSee('Promo Jalan')->assertDontSee('Promo Nanti')
        ->call('resetFilters')
        ->set('filters.period_from', today()->addDays(10)->toDateString())
        ->assertSee('Promo Nanti')->assertDontSee('Promo Jalan')->assertDontSee('Promo Lewat')
        ->call('resetFilters')
        ->set('filters.period_until', today()->toDateString())
        ->assertSee('Promo Lewat')->assertDontSee('Promo Jalan')->assertDontSee('Promo Nanti');
});

test('payment methods filter by each flag', function () {
    Feature::activate(PaymentMethodFeature::class);
    actingAs(User::firstOrFail());
    filtersLaneMethod('Kas Laci', ['is_cash' => true]);
    filtersLaneMethod('Dompet Digital', [
        'is_wallet' => true,
        'is_qris' => true,
    ]);
    filtersLaneMethod('Kartu Debit', ['is_debit' => true]);

    Livewire::test(PaymentMethodIndex::class)
        ->set('filters.is_wallet', '1')
        ->assertSee('Dompet Digital')->assertDontSee('Kas Laci')->assertDontSee('Kartu Debit')
        ->assertSee(__('Wallet').': '.__('Yes'))
        ->call('clearFilter', 'is_wallet')
        ->set('filters.is_qris', '0')
        ->set('filters.is_cash', '0')
        ->assertSee('Kartu Debit')->assertDontSee('Kas Laci')->assertDontSee('Dompet Digital')
        ->call('resetFilters')
        ->set('filters.is_debit', '1')
        ->assertSee('Kartu Debit')->assertDontSee('Kas Laci');
});

test('cash drawers filter still open yes and no', function () {
    actingAs(User::firstOrFail());
    $open = salesLaneDrawer();
    $closed = salesLaneDrawer([
        'closed_by' => User::firstOrFail()->id,
        'closed_at' => now(),
        'counted_cash' => 100000,
    ]);

    Livewire::test(CashDrawerIndex::class)
        ->set('filters.open', '1')
        ->assertSee('data-test="drawer-row-'.$open->id.'"', false)->assertDontSee('data-test="drawer-row-'.$closed->id.'"', false)
        ->set('filters.open', '0')
        ->assertSee('data-test="drawer-row-'.$closed->id.'"', false)->assertDontSee('data-test="drawer-row-'.$open->id.'"', false)
        ->assertSee('data-test="filter-chip-open"', false)
        ->call('clearFilter', 'open')
        ->assertSee('data-test="drawer-row-'.$open->id.'"', false)->assertSee('data-test="drawer-row-'.$closed->id.'"', false);
});
