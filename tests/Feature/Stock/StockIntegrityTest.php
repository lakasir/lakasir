<?php

use App\Constants\StockOpnameStatus;
use App\Events\RecalculateEvent;
use App\Filament\Tenant\Resources\ProductResource\Pages\EditProduct;
use App\Filament\Tenant\Resources\ProductResource\Pages\ViewProduct;
use App\Filament\Tenant\Resources\ProductResource\RelationManagers\StocksRelationManager;
use App\Filament\Tenant\Resources\PurchasingResource\Pages\ViewPurchasing;
use App\Filament\Tenant\Resources\PurchasingResource\RelationManagers\StocksRelationManager as PurchasingStocks;
use App\Filament\Tenant\Resources\StockOpnameResource\Pages\ViewStockOpname;
use App\Filament\Tenant\Resources\StockOpnameResource\RelationManagers\StockOpnameItemsRelationManager;
use App\Models\Company;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Product;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Setting;
use App\Models\Tenants\Stock;
use App\Models\Tenants\StockOpname;
use App\Models\Tenants\StockOpnameItem;
use App\Models\Tenants\Supplier;
use App\Models\Tenants\User;
use App\Services\Tenants\CheckoutProducts;
use App\Services\Tenants\ProductService;
use App\Services\Tenants\SellingService;
use App\Services\Tenants\StockOpnameItemService;
use App\Services\Tenants\StockOpnameService;
use App\Services\Tenants\StockService;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Setting::set('selling_method', 'fifo');
    Cache::clear();
    actingAs(User::firstOrFail());
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
    $this->product = Product::factory()->create([
        'initial_price' => 10000,
        'selling_price' => 20000,
        'stock' => 10,
    ]);
});

function integritySell(Product $product, int $qty): void
{
    app()->forgetInstance(CheckoutProducts::class);

    app(SellingService::class)->checkout([
        'payment_method_id' => PaymentMethod::where('is_cash', true)->firstOrFail()->id,
        'friend_price' => false,
        'payed_money' => 10000000,
        'products' => [
            [
                'product_id' => $product->id,
                'qty' => $qty,
            ],
        ],
    ]);
}

function integrityOpname(): StockOpname
{
    return (new StockOpnameService)->create([
        'number' => 'SO-'.uniqid(),
        'pic' => 'Owner',
        'date' => now(),
        'status' => StockOpnameStatus::pending,
    ]);
}

function integrityItem(StockOpname $opname, Product $product, float $actual): StockOpnameItem
{
    return $opname->stockOpnameItems()->create([
        'product_id' => $product->id,
        'adjustment_type' => 'lost',
        'current_stock' => $product->fresh()->stock,
        'actual_stock' => $actual,
        'missing_stock' => $product->fresh()->stock - $actual,
    ]);
}

function integrityStocks(Product $product)
{
    return Livewire::test(StocksRelationManager::class, [
        'ownerRecord' => $product,
        'pageClass' => ViewProduct::class,
    ]);
}

function integrityItems(StockOpname $opname)
{
    return Livewire::test(StockOpnameItemsRelationManager::class, [
        'ownerRecord' => $opname,
        'pageClass' => ViewStockOpname::class,
    ]);
}

test('a price-only edit of a stock entry keeps the stock and the initial stock', function () {
    $stock = $this->product->stocks()->firstOrFail();
    integritySell($this->product, 3);

    integrityStocks($this->product)
        ->callTableAction('edit', $stock, ['selling_price' => 25000])
        ->assertHasNoTableActionErrors();

    expect($stock->fresh()->stock)->toBe(7.0)
        ->and($stock->fresh()->init_stock)->toBe(10.0)
        ->and($stock->fresh()->selling_price)->toBe(25000.0)
        ->and($this->product->fresh()->stock)->toBe(7.0)
        ->and($this->product->fresh()->selling_price)->toBe(25000.0);
});

test('a sale made while the stock form is open is not overwritten', function (float $entered, float $stockAfter, float $initAfter) {
    $stock = $this->product->stocks()->firstOrFail();
    $form = integrityStocks($this->product)->mountTableAction('edit', $stock);
    integritySell($this->product, 3);

    $form->setTableActionData(['stock' => $entered])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    expect($stock->fresh()->stock)->toBe($stockAfter)
        ->and($stock->fresh()->init_stock)->toBe($initAfter)
        ->and($this->product->fresh()->stock)->toBe($stockAfter);
})->with([
    'quantity unchanged' => [10, 7, 10],
    'two added' => [12, 9, 12],
    'one removed' => [9, 6, 9],
]);

test('a correction below what was sold in between is refused', function () {
    $stock = $this->product->stocks()->firstOrFail();
    $form = integrityStocks($this->product)->mountTableAction('edit', $stock);
    integritySell($this->product, 8);

    $form->setTableActionData(['stock' => 5])->callMountedTableAction();

    expect($stock->fresh()->stock)->toBe(2.0)
        ->and($stock->fresh()->init_stock)->toBe(10.0);
});

test('the service adds the change to the row as it is now, not to the stale model', function () {
    $stale = $this->product->stocks()->firstOrFail();
    integritySell($this->product, 3);

    (new StockService)->update($stale, [
        'stock' => 12,
        'product_id' => $this->product->id,
    ]);

    expect($stale->fresh()->stock)->toBe(9.0)
        ->and($stale->stock)->toBe(9.0);

    expect(fn () => (new StockService)->update($stale, [
        'stock' => -1,
        'product_id' => $this->product->id,
    ]))->toThrow(ValidationException::class);
});

test('a stock entry cannot be moved to a product of another shop', function () {
    $stock = $this->product->stocks()->firstOrFail();
    $shop = Company::getCurrent();
    Company::create(['name' => 'Toko B'])->makeCurrent();
    $foreign = Product::factory()->create();
    $shop->makeCurrent();

    expect(fn () => (new StockService)->update($stock, [
        'stock' => 10,
        'product_id' => $foreign->id,
    ]))->toThrow(ModelNotFoundException::class)
        ->and($stock->fresh()->product_id)->toBe($this->product->id);
});

test('the quantity of a purchasing item is still editable and scannable', function () {
    $purchasing = Purchasing::create([
        'user_id' => auth()->id(),
        'supplier_id' => Supplier::create(['name' => 'Supplier'])->id,
        'payment_method_id' => PaymentMethod::firstOrFail()->id,
        'number' => 'PO-1',
        'date' => now(),
        'due_date' => now(),
        'total_initial_price' => 0,
        'total_selling_price' => 0,
        'status' => 'pending',
    ]);
    $stock = (new StockService)->create([
        'product_id' => $this->product->id,
        'stock' => 4,
        'initial_price' => 10000,
        'selling_price' => 20000,
    ], $purchasing);

    Livewire::test(PurchasingStocks::class, [
        'ownerRecord' => $purchasing,
        'pageClass' => ViewPurchasing::class,
    ])->call('updateTableColumnState', 'init_stock', (string) $stock->id, '6');

    expect($stock->fresh()->stock)->toBe(6.0)
        ->and($stock->fresh()->init_stock)->toBe(6.0)
        ->and((float) $purchasing->fresh()->total_initial_price)->toBe(60000.0);

    Livewire::test(ViewPurchasing::class, ['record' => $purchasing->id])
        ->call('storeProductUsingBarcode', $this->product->sku);

    expect($stock->fresh()->stock)->toBe(7.0)
        ->and($stock->fresh()->init_stock)->toBe(7.0);
});

test('a recount uses the stock at the time of the recount', function () {
    $opname = integrityOpname();
    $item = integrityItem($opname, $this->product, 9);
    integritySell($this->product, 3);

    integrityItems($opname)->call('updateTableColumnState', 'actual_stock', (string) $item->id, '6');

    expect($item->fresh()->current_stock)->toBe(7.0)
        ->and($item->fresh()->missing_stock)->toBe(1.0);

    (new StockOpnameService)->updateStatus($opname->fresh(), StockOpnameStatus::approved);

    expect($this->product->fresh()->stock)->toBe(6.0);
});

test('a recount through the edit form uses the stock at the time it is saved', function () {
    $opname = integrityOpname();
    $item = integrityItem($opname, $this->product, 9);
    $form = integrityItems($opname)->mountTableAction('edit', $item);
    integritySell($this->product, 3);

    $form->setTableActionData([
        'actual_stock' => 6,
        'current_stock' => 10,
        'missing_stock' => 4,
    ])->callMountedTableAction()->assertHasNoTableActionErrors();

    expect($item->fresh()->current_stock)->toBe(7.0)
        ->and($item->fresh()->missing_stock)->toBe(1.0);
});

test('changing only the reason keeps the count as it was made', function () {
    $opname = integrityOpname();
    $item = integrityItem($opname, $this->product, 9);
    integritySell($this->product, 3);

    integrityItems($opname)->call('updateTableColumnState', 'adjustment_type', (string) $item->id, 'broken');

    expect($item->fresh()->adjustment_type)->toBe('broken')
        ->and($item->fresh()->current_stock)->toBe(10.0)
        ->and($item->fresh()->missing_stock)->toBe(1.0);
});

test('a new count uses the stock at save and adding a product again recounts its row', function () {
    $opname = integrityOpname();
    $form = integrityItems($opname)
        ->mountTableAction('create')
        ->setTableActionData([
            'product_id' => $this->product->id,
            'adjustment_type' => 'lost',
            'current_stock' => 10,
            'actual_stock' => 6,
            'missing_stock' => 4,
        ]);
    integritySell($this->product, 3);
    $form->callMountedTableAction()->assertHasNoTableActionErrors();

    integrityItems($opname)->callTableAction('create', data: [
        'product_id' => $this->product->id,
        'adjustment_type' => 'lost',
        'actual_stock' => 5,
    ])->assertHasNoTableActionErrors();

    expect($opname->stockOpnameItems()->count())->toBe(1);

    (new StockOpnameService)->updateStatus($opname->fresh(), StockOpnameStatus::approved);

    expect($this->product->fresh()->stock)->toBe(5.0);
});

test('moving a count to a product that is already counted leaves one row for it', function () {
    $other = Product::factory()->create(['stock' => 10]);
    $opname = integrityOpname();
    integrityItem($opname, $this->product, 9);
    $moved = integrityItem($opname, $other, 9);

    (new StockOpnameItemService)->update($moved, [
        'product_id' => $this->product->id,
        'actual_stock' => 8,
    ]);
    (new StockOpnameService)->updateStatus($opname, StockOpnameStatus::approved);

    expect($opname->stockOpnameItems()->count())->toBe(1)
        ->and($this->product->fresh()->stock)->toBe(8.0)
        ->and($other->fresh()->stock)->toBe(10.0);
});

test('sales between the count and the approval stay subtracted once', function () {
    $opname = integrityOpname();
    integrityItem($opname, $this->product, 9);
    integritySell($this->product, 3);

    (new StockOpnameService)->updateStatus($opname, StockOpnameStatus::approved);

    expect($this->product->fresh()->stock)->toBe(6.0);
});

test('approving the same opname twice moves the stock once', function () {
    $opname = integrityOpname();
    integrityItem($opname, $this->product, 8);
    $second = StockOpname::findOrFail($opname->id);

    (new StockOpnameService)->updateStatus($opname, StockOpnameStatus::approved);
    (new StockOpnameService)->updateStatus($second, StockOpnameStatus::approved);

    expect($this->product->fresh()->stock)->toBe(8.0);
});

test('an opname that finds units of a sold-out product adds them', function (string $method) {
    Setting::set('selling_method', $method);
    integritySell($this->product, 10);
    expect($this->product->fresh()->stock)->toBe(0.0);

    $opname = integrityOpname();
    integrityItem($opname, $this->product, 4);
    (new StockOpnameService)->updateStatus($opname, StockOpnameStatus::approved);

    expect($this->product->fresh()->stock)->toBe(4.0)
        ->and((float) $this->product->stocks()->sum('stock'))->toBe(4.0);
})->with([
    'fifo',
    'lifo',
    'normal',
]);

test('an approval that would take more than the stock changes nothing', function () {
    $other = Product::factory()->create(['stock' => 10]);
    $opname = integrityOpname();
    integrityItem($opname, $other, 8);
    integrityItem($opname, $this->product, 0);
    integritySell($this->product, 3);

    expect(fn () => (new StockOpnameService)->updateStatus($opname, StockOpnameStatus::approved))
        ->toThrow(ValidationException::class);

    Livewire::test(ViewStockOpname::class, ['record' => $opname->id])
        ->callAction('update_status', ['status' => StockOpnameStatus::approved])
        ->assertNotified();

    expect($other->fresh()->stock)->toBe(10.0)
        ->and($this->product->fresh()->stock)->toBe(7.0)
        ->and($opname->fresh()->status)->toBe(StockOpnameStatus::pending);
});

test('deleting a pending opname does not change the stock', function () {
    $opname = integrityOpname();
    integrityItem($opname, $this->product, 8);

    (new StockOpnameService)->delete($opname);

    expect($this->product->fresh()->stock)->toBe(10.0)
        ->and(StockOpname::count())->toBe(0)
        ->and(StockOpnameItem::count())->toBe(0);
});

test('an edited product price survives a sale', function (string $method, string $door) {
    Setting::set('selling_method', $method);
    $prices = [
        'initial_price' => 12000,
        'selling_price' => 25000,
    ];

    match ($door) {
        'service' => (new ProductService)->update($this->product->fresh(), $prices),
        'model' => $this->product->fresh()->update($prices),
        'panel' => Livewire::test(EditProduct::class, ['record' => $this->product->id])
            ->fillForm($prices)
            ->call('save')
            ->assertHasNoFormErrors(),
    };

    integritySell($this->product, 1);

    expect($this->product->fresh()->selling_price)->toBe(25000.0)
        ->and($this->product->fresh()->initial_price)->toBe(12000.0)
        ->and($this->product->fresh()->stock)->toBe(9.0);
})->with([
    'fifo',
    'lifo',
    'normal',
])->with([
    'service',
    'model',
    'panel',
]);

test('an edited price only changes the batch the product sells from', function (string $method, string $active) {
    Setting::set('selling_method', $method);
    $old = $this->product->stocks()->firstOrFail();
    $old->forceFill(['created_at' => now()->subDay()])->save();
    $new = Stock::factory()->create([
        'product_id' => $this->product->id,
        'stock' => 5,
        'init_stock' => 5,
        'initial_price' => 11000,
        'selling_price' => 22000,
    ]);
    RecalculateEvent::dispatch($this->product->fresh(), []);

    $this->product->fresh()->update(['selling_price' => 30000]);

    expect($old->fresh()->selling_price)->toBe($active === 'old' ? 30000.0 : 20000.0)
        ->and($new->fresh()->selling_price)->toBe($active === 'new' ? 30000.0 : 22000.0);

    if ($method === 'fifo') {
        integritySell($this->product, 10);
        expect($this->product->fresh()->selling_price)->toBe(22000.0);
    }
})->with([
    ['fifo', 'old'],
    ['lifo', 'new'],
    ['normal', 'new'],
]);
