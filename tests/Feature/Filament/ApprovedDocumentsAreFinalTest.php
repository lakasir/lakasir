<?php

use App\Constants\PurchasingStatus;
use App\Filament\Tenant\Resources\PurchasingResource\Pages\EditPurchasing;
use App\Filament\Tenant\Resources\PurchasingResource\Pages\ListPurchasings;
use App\Filament\Tenant\Resources\PurchasingResource\Pages\ViewPurchasing;
use App\Filament\Tenant\Resources\StockOpnameResource\Pages\EditStockOpname;
use App\Filament\Tenant\Resources\StockOpnameResource\Pages\ViewStockOpname;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Product;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\StockOpname;
use App\Models\Tenants\Supplier;
use App\Models\Tenants\User;
use App\Services\Tenants\PurchasingService;
use App\Services\Tenants\StockOpnameService;
use App\Services\Tenants\StockService;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
    actingAs(User::firstOrFail());
    $this->product = Product::factory()->create([
        'initial_price' => 10000,
        'selling_price' => 20000,
        'stock' => 10,
    ]);
});

function finalPurchasing(): Purchasing
{
    $purchasing = Purchasing::create([
        'user_id' => auth()->id(),
        'supplier_id' => Supplier::create(['name' => 'Supplier'])->id,
        'payment_method_id' => PaymentMethod::firstOrFail()->id,
        'number' => 'PO-1',
        'date' => '2026-12-01',
        'due_date' => '2026-12-02',
        'total_initial_price' => 0,
        'total_selling_price' => 0,
        'status' => 'pending',
        'payment_status' => false,
    ]);
    (new StockService)->create([
        'product_id' => test()->product->id,
        'stock' => 4,
        'initial_price' => 10000,
        'selling_price' => 20000,
    ], $purchasing);

    return $purchasing->fresh();
}

function finalOpname(): StockOpname
{
    $opname = StockOpname::create([
        'number' => 'SO-1',
        'pic' => 'Owner',
        'date' => '2026-12-01',
        'status' => 'pending',
    ]);
    $opname->stockOpnameItems()->create([
        'product_id' => test()->product->id,
        'adjustment_type' => 'lost',
        'current_stock' => 10,
        'actual_stock' => 8,
        'missing_stock' => 2,
    ]);

    return $opname->fresh();
}

function finalApprove(Purchasing|StockOpname $record): void
{
    $service = $record instanceof Purchasing ? new PurchasingService : new StockOpnameService;
    $service->updateStatus($record->fresh(), 'approved');
}

dataset('documents', [
    'purchasing' => [fn () => finalPurchasing(), EditPurchasing::class],
    'stock opname' => [fn () => finalOpname(), EditStockOpname::class],
]);

test('the edit page of an approved document does not open', function (Purchasing|StockOpname $record, string $page) {
    Livewire::test($page, ['record' => $record->id])->assertOk();
    finalApprove($record);

    Livewire::test($page, ['record' => $record->id])->assertForbidden();
})->with('documents');

test('a form opened before the approval cannot be saved after it', function (Purchasing|StockOpname $record, string $page) {
    $form = Livewire::test($page, ['record' => $record->id])->fillForm(['date' => '2026-12-20']);
    finalApprove($record);

    $form->call('save')->assertForbidden();

    expect((string) $record->fresh()->date)->toStartWith('2026-12-01');
})->with('documents');

test('an opname cannot be deleted from an edit page opened before the approval', function () {
    $opname = finalOpname();
    $page = Livewire::test(EditStockOpname::class, ['record' => $opname->id]);
    finalApprove($opname);

    $page->call('mountAction', 'delete')->call('callMountedAction');

    expect(StockOpname::find($opname->id))->not->toBeNull();
});

test('an approved purchasing can still be marked as paid', function () {
    $purchasing = finalPurchasing();
    finalApprove($purchasing);

    Livewire::test(ListPurchasings::class)->callTableAction('set_paid', $purchasing);

    expect((bool) $purchasing->fresh()->payment_status)->toBeTrue();
});

test('scanning into an approved document still explains why it is refused', function (string $page, Closure $make) {
    $record = $make();
    finalApprove($record);

    Livewire::test($page, ['record' => $record->id])
        ->call('storeProductUsingBarcode', $this->product->sku)
        ->assertOk()
        ->assertNotified();
})->with([
    'purchasing' => [ViewPurchasing::class, fn () => finalPurchasing()],
    'stock opname' => [ViewStockOpname::class, fn () => finalOpname()],
]);

test('a second approval of a purchasing changes nothing', function () {
    $purchasing = finalPurchasing();
    $stale = Purchasing::findOrFail($purchasing->id);
    $stale->load('stocks');
    $service = new PurchasingService;

    $this->travelTo('2026-12-10 10:00:00');
    $service->updateStatus($purchasing, PurchasingStatus::approved);
    $batch = $purchasing->stocks()->firstOrFail();
    (new StockService)->reduceStock($this->product->fresh(), 12);
    $before = $this->product->stocks()->sum('stock');
    $approvedAt = $purchasing->fresh()->approved_at;

    $this->travelTo('2026-12-11 10:00:00');
    $service->updateStatus($stale, PurchasingStatus::approved);

    expect($this->product->stocks()->sum('stock'))->toBe($before)
        ->and($batch->fresh()->init_stock)->toBe(4.0)
        ->and($purchasing->fresh()->approved_at)->toBe($approvedAt);
});

test('a stale page cannot move an approved purchasing back', function () {
    $purchasing = finalPurchasing();
    $stale = Purchasing::findOrFail($purchasing->id);

    (new PurchasingService)->updateStatus($purchasing, PurchasingStatus::approved);
    (new PurchasingService)->updateStatus($stale, PurchasingStatus::reviewing);

    expect($purchasing->fresh()->status)->toBe(PurchasingStatus::approved);
});
