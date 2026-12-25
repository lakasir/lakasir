<?php

use App\Constants\PurchasingStatus;
use App\Constants\StockOpnameStatus;
use App\Features\ProductStock;
use App\Features\Purchasing as PurchasingFeature;
use App\Features\StockOpname as StockOpnameFeature;
use App\Livewire\App\Products\Show as ProductShow;
use App\Livewire\App\Purchasings\Show as PurchasingShow;
use App\Livewire\App\StockOpnames\Show as StockOpnameShow;
use App\Models\Tenants\Product;
use App\Models\Tenants\Stock;
use App\Models\Tenants\StockOpname;
use App\Models\Tenants\StockOpnameItem;
use App\Models\Tenants\User;
use App\Services\MobileApp\ProductStockHistory;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

require_once __DIR__.'/helpers.php';
require_once __DIR__.'/../Purchasing/helpers.php';

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Feature::activate(ProductStock::class);
    Feature::activate(StockOpnameFeature::class);
    Feature::activate(PurchasingFeature::class);
});

function stockHistoryLaneOpnameItem(StockOpname $opname, Product $product, float $actual): StockOpnameItem
{
    return StockOpnameItem::create([
        'stock_opname_id' => $opname->id,
        'product_id' => $product->id,
        'adjustment_type' => 'manual_input',
        'current_stock' => (float) $product->stock,
        'actual_stock' => $actual,
        'missing_stock' => (float) $product->stock - $actual,
    ]);
}

/**
 * @return array<string, array<string, mixed>>
 */
function stockHistoryLaneEntries(Product $product, ?string $kind = null): array
{
    return (new ProductStockHistory)->entries($product->fresh(), $kind, 50)->keyBy('key')->all();
}

test('an approved stock opname shows in the stock history with its sign, quantity, link and user', function () {
    actingAs($user = User::firstOrFail());
    $short = catalogLaneProduct([
        'name' => 'Kopi Kurang',
        'stock' => 10,
    ]);
    $extra = catalogLaneProduct([
        'name' => 'Kopi Lebih',
        'stock' => 10,
    ]);
    $opname = StockOpname::create([
        'number' => 'SO-HIST-1',
        'pic' => 'Owner',
        'user_id' => $user->id,
        'date' => now()->toDateString(),
        'status' => StockOpnameStatus::pending,
    ]);
    $shortItem = stockHistoryLaneOpnameItem($opname, $short, 7);
    $extraItem = stockHistoryLaneOpnameItem($opname, $extra, 12);

    expect(stockHistoryLaneEntries($short, ProductStockHistory::OPNAME))->toBe([]);

    Livewire::test(StockOpnameShow::class, ['record' => $opname->id])
        ->set('status', StockOpnameStatus::approved)
        ->call('updateStatus')
        ->assertHasNoErrors();

    expect((float) $short->fresh()->stock)->toBe(7.0)
        ->and((float) $short->fresh()->stocks()->sum('stock'))->toBe(7.0)
        ->and((float) $extra->fresh()->stock)->toBe(12.0)
        ->and((float) $extra->fresh()->stocks()->sum('stock'))->toBe(12.0)
        ->and(Stock::where('product_id', $short->id)->count())->toBe(1);

    $minus = stockHistoryLaneEntries($short)['opname-'.$shortItem->id];
    $plus = stockHistoryLaneEntries($extra)['opname-'.$extraItem->id];

    expect($minus['qty'])->toBe(-3.0)
        ->and($minus['reference'])->toBe('SO-HIST-1')
        ->and((int) $minus['reference_id'])->toBe($opname->id)
        ->and($minus['user'])->toBe($user->name ?: 'Owner')
        ->and($plus['qty'])->toBe(2.0);

    Livewire::test(ProductShow::class, ['record' => $short->id])
        ->assertSet('tab', 'stocks')
        ->assertSee('data-test="stock-entry-opname-'.$shortItem->id.'"', false)
        ->assertSee('SO-HIST-1')
        ->assertSee('−3')
        ->assertSee(route('app.stock-opnames.show', ['record' => $opname->id]), false);

    expect((float) $short->fresh()->stock)->toBe(7.0);
});

test('a pending stock opname is not in the history', function () {
    actingAs(User::firstOrFail());
    $product = catalogLaneProduct(['stock' => 10]);
    $opname = StockOpname::create([
        'number' => 'SO-WAIT',
        'pic' => 'Owner',
        'user_id' => User::firstOrFail()->id,
        'date' => now()->toDateString(),
        'status' => StockOpnameStatus::reviewing,
    ]);
    stockHistoryLaneOpnameItem($opname, $product, 4);

    expect(stockHistoryLaneEntries($product, ProductStockHistory::OPNAME))->toBe([]);

    Livewire::test(ProductShow::class, ['record' => $product->id])->assertDontSee('SO-WAIT');
});

test('a purchase shows as pending until approved, then as a purchase with its supplier and link', function () {
    actingAs(purchasingLaneOwner());
    $product = catalogLaneProduct(['stock' => 10]);
    $purchasing = purchasingLanePurchasing(['number' => 'PO-HIST-1']);
    $batch = Stock::create([
        'product_id' => $product->id,
        'purchasing_id' => $purchasing->id,
        'stock' => 5,
        'init_stock' => 5,
        'initial_price' => 5000,
        'selling_price' => 8000,
        'date' => now(),
    ]);

    $pending = stockHistoryLaneEntries($product)['purchase-'.$batch->id];
    expect($pending['pending'])->toBeTrue()
        ->and($pending['status'])->toBe(PurchasingStatus::pending)
        ->and((float) $product->fresh()->stocks()->sum('stock'))->toBe(10.0);

    Livewire::test(PurchasingShow::class, ['record' => $purchasing->id])
        ->set('status', PurchasingStatus::approved)
        ->call('updateStatus')
        ->assertHasNoErrors();

    $entry = stockHistoryLaneEntries($product)['purchase-'.$batch->id];
    expect($entry['pending'])->toBeFalse()
        ->and($entry['qty'])->toBe(5.0)
        ->and($entry['status'])->toBe(PurchasingStatus::approved)
        ->and($entry['supplier'])->toBe('PT Sumber')
        ->and($entry['reference'])->toBe('PO-HIST-1')
        ->and((float) $product->fresh()->stock)->toBe(15.0)
        ->and((float) $product->fresh()->stocks()->sum('stock'))->toBe(15.0);

    Livewire::test(ProductShow::class, ['record' => $product->id])
        ->assertSee('data-test="stock-entry-purchase-'.$batch->id.'"', false)
        ->assertSee('PO-HIST-1')
        ->assertSee('PT Sumber')
        ->assertSee(route('app.purchasings.show', ['record' => $purchasing->id]), false)
        ->assertDontSee('data-test="stock-delete-'.$batch->id.'"', false);
});

test('the timeline is sorted newest first and filters by kind', function () {
    actingAs($user = User::firstOrFail());
    $product = catalogLaneProduct(['stock' => 10]);
    $opening = $product->stocks()->firstOrFail();
    $opening->forceFill(['created_at' => now()->subDays(3)])->save();
    $purchasing = purchasingLanePurchasing([
        'number' => 'PO-ORDER',
        'status' => PurchasingStatus::approved,
        'approved_at' => now()->subDays(2),
    ]);
    $batch = Stock::create([
        'product_id' => $product->id,
        'purchasing_id' => $purchasing->id,
        'stock' => 2,
        'init_stock' => 2,
        'initial_price' => 5000,
        'selling_price' => 8000,
        'date' => now(),
        'is_ready' => true,
    ]);
    $opname = StockOpname::create([
        'number' => 'SO-ORDER',
        'pic' => 'Owner',
        'user_id' => $user->id,
        'date' => now()->toDateString(),
        'status' => StockOpnameStatus::approved,
        'approved_at' => now()->subDay(),
    ]);
    $item = stockHistoryLaneOpnameItem($opname, $product, 11);

    expect(array_keys(stockHistoryLaneEntries($product)))
        ->toBe([
            'opname-'.$item->id,
            'purchase-'.$batch->id,
            'manual-'.$opening->id,
        ]);

    Livewire::test(ProductShow::class, ['record' => $product->id])
        ->set('stockKind', ProductStockHistory::PURCHASE)
        ->assertSee('PO-ORDER')
        ->assertDontSee('SO-ORDER')
        ->set('stockKind', ProductStockHistory::OPNAME)
        ->assertSee('SO-ORDER')
        ->assertDontSee('PO-ORDER')
        ->set('stockKind', 'nope')
        ->assertSet('stockKind', '')
        ->assertSee('PO-ORDER')
        ->assertSee('SO-ORDER');
});

test('purchase entries are read only in the product stock history', function () {
    actingAs(purchasingLaneOwner());
    $product = catalogLaneProduct(['stock' => 10]);
    $manual = $product->stocks()->firstOrFail();
    $purchasing = purchasingLanePurchasing(['status' => PurchasingStatus::approved]);
    $batch = Stock::create([
        'product_id' => $product->id,
        'purchasing_id' => $purchasing->id,
        'stock' => 4,
        'init_stock' => 4,
        'initial_price' => 5000,
        'selling_price' => 8000,
        'date' => now(),
        'is_ready' => true,
    ]);

    Livewire::test(ProductShow::class, ['record' => $product->id])
        ->assertSee('data-test="stock-delete-'.$manual->id.'"', false)
        ->call('toggleSelecting')
        ->call('toggleSelected', $manual->id)
        ->call('toggleSelected', $batch->id)
        ->call('deleteSelected');

    expect(Stock::find($manual->id))->toBeNull()
        ->and(Stock::find($batch->id))->not->toBeNull();
});

test('a purchase entry cannot be deleted from the product screen', function () {
    actingAs(purchasingLaneOwner());
    $product = catalogLaneProduct(['stock' => 10]);
    $purchasing = purchasingLanePurchasing(['status' => PurchasingStatus::approved]);
    $batch = Stock::create([
        'product_id' => $product->id,
        'purchasing_id' => $purchasing->id,
        'stock' => 4,
        'init_stock' => 4,
        'initial_price' => 5000,
        'selling_price' => 8000,
        'date' => now(),
        'is_ready' => true,
    ]);

    expect(fn () => Livewire::test(ProductShow::class, ['record' => $product->id])->call('deleteStock', $batch->id))
        ->toThrow(ModelNotFoundException::class);

    expect(Stock::find($batch->id))->not->toBeNull();
});
