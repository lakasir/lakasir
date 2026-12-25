<?php

use App\Constants\StockOpnameStatus;
use App\Features\Purchasing as PurchasingFeature;
use App\Features\StockOpname as StockOpnameFeature;
use App\Features\Supplier as SupplierFeature;
use App\Livewire\App\Purchasings\Show as PurchasingShow;
use App\Livewire\App\StockOpnames\Show as StockOpnameShow;
use App\Livewire\App\Support\StatusBadge;
use App\Models\Tenants\StockOpname;
use App\Models\Tenants\User;
use Illuminate\Support\Facades\Blade;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/../Purchasing/helpers.php';

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Feature::activate(PurchasingFeature::class);
    Feature::activate(SupplierFeature::class);
    Feature::activate(StockOpnameFeature::class);
});

function consistencyLaneOpname(): StockOpname
{
    return StockOpname::create([
        'number' => 'SO-CONSISTENT',
        'pic' => 'Owner',
        'date' => now()->toDateString(),
        'status' => StockOpnameStatus::pending,
    ]);
}

test('every status maps to one colour and icon', function (string|bool|null $status, string $color, bool $hasIcon) {
    expect(StatusBadge::color($status))->toBe($color)
        ->and(StatusBadge::icon($status) !== null)->toBe($hasIcon);
})->with([
    ['pending', 'gray', true],
    ['draft', 'gray', true],
    ['reviewing', 'warning', true],
    ['approved', 'success', true],
    ['rejected', 'danger', true],
    ['paid', 'success', true],
    ['Paid off', 'success', true],
    ['unpaid', 'danger', true],
    ['active', 'success', true],
    ['inactive', 'gray', true],
    ['expired', 'danger', true],
    ['deleted', 'danger', true],
    ['open', 'primary', true],
    ['closed', 'gray', true],
    ['non-stock', 'warning', true],
    ['something else', 'gray', false],
    [null, 'gray', false],
]);

test('status labels are translated and paid() picks paid or unpaid', function () {
    app()->setLocale('id');

    expect(StatusBadge::paid(true))->toBe('paid')
        ->and(StatusBadge::paid(false))->toBe('unpaid')
        ->and(StatusBadge::label('approved'))->toBe('Disetujui')
        ->and(StatusBadge::label('unpaid'))->toBe('Belum lunas')
        ->and(StatusBadge::label('custom_state'))->toBe('Custom state');

    $html = Blade::render('<x-ui.status-badge status="rejected" />');
    expect($html)->toContain('data-status="rejected"')->toContain('text-pos-danger')->toContain('Ditolak');
});

test('the indonesian buttons use the imperative form', function () {
    app()->setLocale('id');

    expect(__('Add'))->toBe('Tambah')
        ->and(__('Delete'))->toBe('Hapus')
        ->and(__('Save'))->toBe('Simpan')
        ->and(__('Cancel'))->toBe('Batal')
        ->and(__('Edit'))->toBe('Ubah')
        ->and(__('Close'))->toBe('Tutup')
        ->and(__('Add item'))->toBe('Tambah item')
        ->and(__('Update status'))->toBe('Ubah status');
});

test('the purchasing detail follows the detail pattern', function () {
    actingAs(purchasingLaneOwner());
    $purchasing = purchasingLanePurchasing(['number' => 'PO-PATTERN']);

    $html = get(route('app.purchasings.show', ['record' => $purchasing->id]))->assertOk()->getContent();

    expect($html)
        ->toContain('data-test="detail-status"')
        ->toContain('data-test="detail-actions"')
        ->toContain('data-test="scan-input"')
        ->toContain('data-test="purchasing-add-item"')
        ->toContain('data-test="danger-zone"')
        ->toContain('data-back="'.route('app.purchasings.index').'"')
        ->not->toContain('heroicon-o-camera')
        ->and(substr_count($html, 'data-test="purchasing-totals"'))->toBe(1)
        ->and(strpos($html, 'data-test="detail-status"'))->toBeLessThan(strpos($html, 'data-test="detail-actions"'))
        ->and(strpos($html, 'data-test="purchasing-totals"'))->toBeLessThan(strpos($html, 'data-test="danger-zone"'));
});

test('the purchasing scan input adds the product by its code', function () {
    actingAs(purchasingLaneOwner());
    $purchasing = purchasingLanePurchasing();
    $product = purchasingLaneProduct(['sku' => 'SKU-SCAN-1']);

    Livewire::test(PurchasingShow::class, ['record' => $purchasing->id])
        ->set('barcode', 'SKU-SCAN-1')
        ->call('addByBarcode')
        ->assertSet('barcode', '');

    expect($purchasing->fresh()->stocks()->where('product_id', $product->id)->exists())->toBeTrue();
});

test('the stock opname detail uses the same scan input, status row and danger zone', function () {
    actingAs(purchasingLaneOwner());
    $opname = consistencyLaneOpname();

    Livewire::test(StockOpnameShow::class, ['record' => $opname->id])
        ->assertSeeHtml('data-test="detail-status"')
        ->assertSeeHtml('data-test="scan-input"')
        ->assertSeeHtml('data-test="stock-opname-scan"')
        ->assertSeeHtml('data-test="stock-opname-status"')
        ->assertSeeHtml('data-test="empty-state"')
        ->assertSeeHtml('data-test="danger-zone"');
});

test('the stock opname item sheet picks the product with the product picker and shows computed values', function () {
    actingAs(purchasingLaneOwner());
    $opname = consistencyLaneOpname();
    $opname->update(['user_id' => User::firstOrFail()->id]);
    $product = purchasingLaneProduct([
        'name' => 'Kopi Picker',
        'sku' => 'KOPI-PICK',
        'stock' => 9,
    ]);

    $component = Livewire::test(StockOpnameShow::class, ['record' => $opname->id])
        ->call('openItemSheet')
        ->assertSeeHtml('data-product-picker')
        ->assertSeeHtml('data-test="stock-opname-item-computed"');

    $options = $component->instance()->searchProducts('KOPI-PICK');
    expect($options)->toHaveCount(1)
        ->and($options[0])->toMatchArray([
            'value' => $product->id,
            'label' => 'Kopi Picker',
        ])
        ->and($options[0]['description'])->toContain('KOPI-PICK')->toContain(price_format((float) $product->selling_price));

    $component->set('itemForm.product_id', $product->id)
        ->assertSet('itemForm.product_name', 'Kopi Picker')
        ->assertSet('itemForm.current_stock', 9.0)
        ->set('itemForm.actual_stock', 6)
        ->assertSet('itemForm.missing_stock', 3.0)
        ->set('itemForm.product_id', null)
        ->assertSet('itemForm.current_stock', null)
        ->call('selectProductByCode', 'KOPI-PICK')
        ->assertSet('itemForm.product_id', $product->id)
        ->call('selectProductByCode', 'NOPE')
        ->assertDispatched('app-toast');
});

test('the purchasing item sheet uses the same product picker', function () {
    actingAs(purchasingLaneOwner());
    $purchasing = purchasingLanePurchasing();
    $product = purchasingLaneProduct(['sku' => 'PICK-PO']);

    $component = Livewire::test(PurchasingShow::class, ['record' => $purchasing->id])
        ->call('openAddItem')
        ->assertSeeHtml('data-product-picker');

    expect($component->instance()->searchProducts('PICK-PO')[0]['description'])->toContain('PICK-PO');
});

test('search, scan and form fields share the square field shape', function () {
    $search = Blade::render('<x-ui.search-bar placeholder="x" />');
    $input = Blade::render('<x-ui.input name="x" />');

    expect($search)->not->toContain('rounded-full')->toContain('border-pos-input-border')
        ->and($input)->toContain('border-pos-input-border');
});
