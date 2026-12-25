<?php

use App\Constants\PurchasingStatus;
use App\Features\Purchasing as PurchasingFeature;
use App\Features\Supplier as SupplierFeature;
use App\Livewire\App\Purchasings\Form;
use App\Livewire\App\Purchasings\Index;
use App\Livewire\App\Purchasings\Show;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Stock;
use App\Models\Tenants\Supplier;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Feature::activate(PurchasingFeature::class);
    Feature::activate(SupplierFeature::class);
});

test('the purchasing list renders with stats, searches and filters by status', function () {
    actingAs(purchasingLaneOwner());
    $beras = Supplier::create([
        'name' => 'Toko Beras',
        'phone_number' => '081111111111',
    ]);
    $gula = Supplier::create([
        'name' => 'Toko Gula',
        'phone_number' => '081111111112',
    ]);
    purchasingLanePurchasing([
        'supplier' => $beras,
        'number' => 'PO-BERAS',
    ]);
    purchasingLanePurchasing([
        'supplier' => $gula,
        'number' => 'PO-GULA',
        'status' => PurchasingStatus::approved,
    ]);

    get(route('app.purchasings.index'))->assertOk()->assertSee('PO-BERAS')->assertSee('PO-GULA');

    $list = Livewire::test(Index::class);
    expect($list->instance()->stats)->toBe([
        'approved' => 1,
        'reviewing' => 0,
        'pending' => 1,
    ]);

    $list->set('search', 'Gula')->assertSee('PO-GULA')->assertDontSee('PO-BERAS')
        ->set('search', '')
        ->set('filters.status', PurchasingStatus::pending)
        ->assertSee('PO-BERAS')
        ->assertDontSee('PO-GULA');
});

test('the purchasing list filters by date range', function () {
    actingAs(purchasingLaneOwner());
    purchasingLanePurchasing([
        'number' => 'PO-OLD',
        'date' => now()->subMonth()->toDateString(),
    ]);
    purchasingLanePurchasing([
        'number' => 'PO-NEW',
        'date' => now()->toDateString(),
    ]);

    Livewire::test(Index::class)
        ->set('filters.start_date', now()->subDay()->toDateString())
        ->set('filters.end_date', now()->addDay()->toDateString())
        ->assertSee('PO-NEW')
        ->assertDontSee('PO-OLD')
        ->call('clearFilter', 'start_date|end_date')
        ->assertSee('PO-OLD');
});

test('the purchasing screens are forbidden without read purchasing', function () {
    $purchasing = purchasingLanePurchasing();
    actingAs(purchasingLaneUser());

    get(route('app.purchasings.index'))->assertForbidden();
    get(route('app.purchasings.show', ['record' => $purchasing->id]))->assertForbidden();
    get(route('app.purchasings.create'))->assertForbidden();
});

test('the purchasing screens are forbidden while the feature is off', function () {
    $purchasing = purchasingLanePurchasing();
    actingAs(purchasingLaneOwner());
    Feature::deactivate(PurchasingFeature::class);

    get(route('app.purchasings.index'))->assertForbidden();
    get(route('app.purchasings.show', ['record' => $purchasing->id]))->assertForbidden();
});

test('a reader cannot create, edit or delete purchases', function () {
    $purchasing = purchasingLanePurchasing();
    actingAs(purchasingLaneUser(permissions: ['read purchasing']));

    get(route('app.purchasings.show', ['record' => $purchasing->id]))->assertOk()
        ->assertDontSee('data-test="purchasing-edit"', false)
        ->assertDontSee('data-test="purchasing-delete"', false);
    get(route('app.purchasings.create'))->assertForbidden();
    get(route('app.purchasings.edit', ['record' => $purchasing->id]))->assertForbidden();
});

test('a purchase is created through the purchasing service', function () {
    actingAs(purchasingLaneOwner());
    $supplier = Supplier::create([
        'name' => 'PT Sumber',
        'phone_number' => '081234567890',
    ]);
    $method = purchasingLanePaymentMethod();

    Livewire::test(Form::class)
        ->assertSet('form.date', now()->toDateString())
        ->call('save')
        ->assertHasErrors([
            'form.supplier_id',
            'form.payment_method_id',
            'form.due_date',
        ])
        ->set('form.supplier_id', $supplier->id)
        ->assertSee('081234567890')
        ->set('form.payment_method_id', $method->id)
        ->set('form.due_date', now()->addWeek()->toDateString())
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    $purchasing = Purchasing::firstOrFail();
    expect($purchasing->number)->toStartWith('PO-'.now()->format('Ymd'))
        ->and($purchasing->user_id)->toBe(purchasingLaneOwner()->id)
        ->and($purchasing->status)->toBe(PurchasingStatus::pending)
        ->and((float) $purchasing->total_initial_price)->toBe(0.0);
});

test('a supplier can be created inline from the purchase form', function () {
    actingAs(purchasingLaneOwner());

    Livewire::test(Form::class)
        ->call('openSupplierSheet')
        ->call('createSupplier')
        ->assertHasErrors([
            'newSupplier.name',
            'newSupplier.phone_number',
        ])
        ->set('newSupplier.name', 'CV Baru')
        ->set('newSupplier.phone_number', '081234567890')
        ->call('createSupplier')
        ->assertHasNoErrors()
        ->assertSet('form.supplier_id', Supplier::where('name', 'CV Baru')->value('id'));
});

test('a purchase is edited, but not once approved', function () {
    actingAs(purchasingLaneOwner());
    $purchasing = purchasingLanePurchasing();

    Livewire::test(Form::class, ['record' => $purchasing->id])
        ->set('form.due_date', now()->addMonth()->toDateString())
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('app.purchasings.show', ['record' => $purchasing->id]));

    expect($purchasing->fresh()->due_date)->toStartWith(now()->addMonth()->toDateString());

    $purchasing->update(['status' => PurchasingStatus::approved]);

    get(route('app.purchasings.edit', ['record' => $purchasing->id]))->assertForbidden();
});

test('items are added, edited and removed and the totals follow', function () {
    actingAs(purchasingLaneOwner());
    $purchasing = purchasingLanePurchasing();
    $product = purchasingLaneProduct();

    $screen = Livewire::test(Show::class, ['record' => $purchasing->id])
        ->call('openAddItem')
        ->call('selectProduct', $product->id)
        ->assertSet('item.initial_price', 5000.0)
        ->set('item.stock', 10)
        ->set('item.initial_price', 9000)
        ->call('saveItem')
        ->assertHasErrors('item.initial_price')
        ->set('item.initial_price', 5000)
        ->call('saveItem')
        ->assertHasNoErrors();

    $stock = Stock::where('purchasing_id', $purchasing->id)->firstOrFail();
    expect((float) $stock->init_stock)->toBe(10.0)
        ->and((float) $purchasing->fresh()->total_initial_price)->toBe(50000.0)
        ->and((float) $purchasing->fresh()->total_selling_price)->toBe(80000.0);

    $screen->call('openEditItem', $stock->id)
        ->assertSet('item.stock', 10.0)
        ->set('item.stock', 4)
        ->call('saveItem')
        ->assertHasNoErrors();

    expect((float) $purchasing->fresh()->total_initial_price)->toBe(20000.0);

    $screen->call('confirmDeleteItem', $stock->id)
        ->assertDispatched('app-confirm')
        ->call('deleteItem', $stock->id);

    expect(Stock::find($stock->id))->toBeNull()
        ->and((float) $purchasing->fresh()->total_initial_price)->toBe(0.0);
});

test('a barcode scan adds the product or bumps its quantity', function () {
    actingAs(purchasingLaneOwner());
    $purchasing = purchasingLanePurchasing();
    purchasingLaneProduct(['sku' => 'SKU-KOPI']);

    Livewire::test(Show::class, ['record' => $purchasing->id])
        ->set('barcode', 'SKU-KOPI')
        ->call('addByBarcode')
        ->set('barcode', 'SKU-KOPI')
        ->call('addByBarcode')
        ->set('barcode', 'NOPE')
        ->call('addByBarcode')
        ->assertDispatched('app-toast', type: 'warning');

    $stock = Stock::where('purchasing_id', $purchasing->id)->sole();
    expect((float) $stock->init_stock)->toBe(2.0)
        ->and((float) $purchasing->fresh()->total_initial_price)->toBe(10000.0);
});

test('a barcode scan is refused when the user is not the purchase PIC', function () {
    $purchasing = purchasingLanePurchasing();
    purchasingLaneProduct(['sku' => 'SKU-KOPI']);
    actingAs(purchasingLaneUser(permissions: ['read purchasing']));

    Livewire::test(Show::class, ['record' => $purchasing->id])
        ->set('barcode', 'SKU-KOPI')
        ->call('addByBarcode')
        ->assertDispatched('app-toast', type: 'warning');

    expect(Stock::where('purchasing_id', $purchasing->id)->exists())->toBeFalse();
});

test('the status cannot change while the purchase has no items', function () {
    actingAs(purchasingLaneOwner());
    $purchasing = purchasingLanePurchasing();

    Livewire::test(Show::class, ['record' => $purchasing->id])
        ->set('status', PurchasingStatus::reviewing)
        ->call('updateStatus')
        ->assertDispatched('app-toast', type: 'danger');

    expect($purchasing->fresh()->status)->toBe(PurchasingStatus::pending);
});

test('approving a purchase readies its stock and locks it', function () {
    actingAs(purchasingLaneOwner());
    $purchasing = purchasingLanePurchasing();
    $product = purchasingLaneProduct();
    Stock::create([
        'product_id' => $product->id,
        'purchasing_id' => $purchasing->id,
        'stock' => 3,
        'init_stock' => 3,
        'initial_price' => 5000,
        'selling_price' => 8000,
        'date' => now(),
    ]);

    Livewire::test(Show::class, ['record' => $purchasing->id])
        ->set('status', PurchasingStatus::approved)
        ->call('updateStatus')
        ->assertHasNoErrors()
        ->assertDispatched('app-toast', type: 'success')
        ->assertDontSee('data-test="purchasing-update-status"', false)
        ->assertDontSee('data-test="purchasing-delete"', false);

    $purchasing->refresh();
    expect($purchasing->status)->toBe(PurchasingStatus::approved)
        ->and($purchasing->approved_at)->not->toBeNull()
        ->and((bool) $purchasing->stocks()->first()->is_ready)->toBeTrue();

    Livewire::test(Show::class, ['record' => $purchasing->id])->call('openAddItem')->assertForbidden();
});

test('only approvers may pick the approved status', function () {
    $purchasing = purchasingLanePurchasing();
    $product = purchasingLaneProduct();
    Stock::create([
        'product_id' => $product->id,
        'purchasing_id' => $purchasing->id,
        'stock' => 1,
        'init_stock' => 1,
        'initial_price' => 5000,
        'selling_price' => 8000,
        'date' => now(),
    ]);
    actingAs(purchasingLaneUser(permissions: ['read purchasing']));

    Livewire::test(Show::class, ['record' => $purchasing->id])
        ->set('status', PurchasingStatus::approved)
        ->call('updateStatus')
        ->assertHasErrors('status')
        ->set('status', PurchasingStatus::reviewing)
        ->call('updateStatus')
        ->assertHasNoErrors();

    expect($purchasing->fresh()->status)->toBe(PurchasingStatus::reviewing);
});

test('the payment status toggles', function () {
    actingAs(purchasingLaneOwner());
    $purchasing = purchasingLanePurchasing();

    Livewire::test(Show::class, ['record' => $purchasing->id])->call('togglePaid');
    expect((bool) $purchasing->fresh()->payment_status)->toBeTrue();

    Livewire::test(Show::class, ['record' => $purchasing->id])->call('togglePaid');
    expect((bool) $purchasing->fresh()->payment_status)->toBeFalse();
});

test('a purchase is deleted, but not once approved', function () {
    actingAs(purchasingLaneOwner());
    $purchasing = purchasingLanePurchasing();
    $approved = purchasingLanePurchasing(['status' => PurchasingStatus::approved]);

    Livewire::test(Show::class, ['record' => $purchasing->id])
        ->call('deleteRecord', $purchasing->id)
        ->assertRedirect(route('app.purchasings.index'));

    expect(Purchasing::find($purchasing->id))->toBeNull();

    Livewire::test(Show::class, ['record' => $approved->id])
        ->call('deleteRecord', $approved->id)
        ->assertForbidden();
});
