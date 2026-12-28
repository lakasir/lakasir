<?php

use App\Constants\PurchasingStatus;
use App\Constants\StockOpnameStatus;
use App\Filament\Tenant\Resources\ProductResource;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Product;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Models\Tenants\Stock;
use App\Models\Tenants\StockOpname;
use App\Models\Tenants\Supplier;
use App\Models\Tenants\User;
use App\Services\Tenants\CheckoutProducts;
use App\Services\Tenants\PurchasingReportService;
use App\Services\Tenants\PurchasingService;
use App\Services\Tenants\SellingService;
use App\Services\Tenants\StockOpnameService;
use App\Services\Tenants\StockService;
use Illuminate\Support\Facades\Cache;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Setting::set('selling_method', 'fifo');
    Cache::clear();
    actingAs(User::firstOrFail());
});

/**
 * @param  array<int, array<string, mixed>>  $lines
 */
function batchSell(array $lines): Selling
{
    app()->forgetInstance(CheckoutProducts::class);

    return app(SellingService::class)->checkout([
        'payment_method_id' => PaymentMethod::where('is_cash', true)->firstOrFail()->id,
        'friend_price' => false,
        'payed_money' => 10000000,
        'products' => $lines,
    ]);
}

function batchProduct(float $stock, float $cost, array $attributes = []): Product
{
    return Product::factory()->create(array_merge([
        'stock' => $stock,
        'initial_price' => $cost,
        'selling_price' => 20000,
        'type' => 'product',
        'is_non_stock' => false,
    ], $attributes));
}

function batchPurchase(Product $product, float $qty, float $cost, float $price): Purchasing
{
    $purchase = Purchasing::create([
        'user_id' => auth()->id(),
        'supplier_id' => Supplier::create(['name' => 'Supplier'])->id,
        'payment_method_id' => PaymentMethod::firstOrFail()->id,
        'number' => 'PO-1',
        'date' => now('Asia/Jakarta')->toDateString(),
        'due_date' => now('Asia/Jakarta')->toDateString(),
        'total_initial_price' => $qty * $cost,
        'total_selling_price' => $qty * $price,
        'status' => PurchasingStatus::pending,
    ]);
    (new StockService)->create([
        'product_id' => $product->id,
        'stock' => $qty,
        'initial_price' => $cost,
        'selling_price' => $price,
    ], $purchase);
    (new PurchasingService)->updateStatus($purchase->fresh(), PurchasingStatus::approved);

    return $purchase->fresh();
}

test('a price edit leaves an approved purchase as it was and the selling price survives a sale', function (string $method) {
    Setting::set('selling_method', $method);
    $product = batchProduct(0, 5000);
    $purchase = batchPurchase($product, 10, 5000, 8000);

    $product->fresh()->update([
        'initial_price' => 6000,
        'selling_price' => 9000,
    ]);
    $selling = batchSell([
        [
            'product_id' => $product->id,
            'qty' => 2,
        ],
    ]);

    $footer = (new PurchasingReportService)->generate([])['footer'];
    $batch = $purchase->stocks()->firstOrFail();

    expect($footer['grand_total_initial_price'])->toBe('50,000')
        ->and($footer['grand_total_selling_price'])->toBe('80,000')
        ->and($batch->initial_price)->toBe(5000.0)
        ->and($batch->selling_price)->toBe(8000.0)
        ->and((float) $selling->total_price)->toBe(18000.0)
        ->and((float) $selling->total_cost)->toBe(10000.0)
        ->and($product->fresh()->selling_price)->toBe(9000.0)
        ->and((float) $product->fresh()->selling_price_calculate)->toBe(9000.0)
        ->and($product->fresh()->initial_price)->toBe(5000.0);

    (new StockService)->update($batch, ['selling_price' => 8500]);

    expect((float) $product->fresh()->selling_price_calculate)->toBe(8500.0);
})->with([
    'fifo',
    'lifo',
    'normal',
]);

test('an edited price holds for every batch on the shelf when the first one sells out', function () {
    $product = batchProduct(2, 4000, ['selling_price' => 7000]);
    $purchase = batchPurchase($product, 10, 5000, 8000);
    $line = [
        [
            'product_id' => $product->id,
            'qty' => 2,
        ],
    ];

    $product->fresh()->update(['selling_price' => 9000]);
    batchSell($line);

    expect((float) batchSell($line)->total_price)->toBe(18000.0)
        ->and((float) $purchase->stocks()->sole()->selling_price)->toBe(8000.0)
        ->and((float) $purchase->stocks()->sole()->initial_price)->toBe(5000.0)
        ->and((new PurchasingReportService)->generate([])['footer']['grand_total_selling_price'])->toBe('80,000');
});

test('selling through a batch does not give its price to the next one', function () {
    $product = batchProduct(2, 4000, ['selling_price' => 7000]);
    batchPurchase($product, 10, 5000, 8000);
    $line = [
        [
            'product_id' => $product->id,
            'qty' => 2,
        ],
    ];

    expect((float) batchSell($line)->total_price)->toBe(14000.0)
        ->and((float) batchSell($line)->total_price)->toBe(16000.0);
});

test('the cost of a sale is the cost of the batches it took', function () {
    $product = batchProduct(1, 5000);
    $product->stocks()->update(['created_at' => now()->subDay()]);
    Stock::factory()->create([
        'product_id' => $product->id,
        'stock' => 10,
        'init_stock' => 10,
        'initial_price' => 10000,
        'selling_price' => 20000,
    ]);
    $product->update(['stock' => 11]);

    $selling = batchSell([
        [
            'product_id' => $product->id,
            'qty' => 2,
        ],
    ]);

    expect((float) $selling->sellingDetails()->sole()->cost)->toBe(15000.0)
        ->and((float) $selling->fresh()->total_cost)->toBe(15000.0);
});

test('the line costs of a mixed sale add up to its total cost', function () {
    $product = batchProduct(12, 1000);
    $product->stocks()->update(['created_at' => now()->subDay()]);
    Stock::factory()->create([
        'product_id' => $product->id,
        'stock' => 20,
        'init_stock' => 20,
        'initial_price' => 1500,
        'selling_price' => 20000,
    ]);
    $product->update(['stock' => 32]);
    $box = $product->priceUnits()->create([
        'unit' => 'box',
        'stock' => 10,
        'selling_price' => 150000,
    ]);
    $nonStock = batchProduct(0, 700, ['is_non_stock' => true]);
    $service = batchProduct(0, 300, ['type' => 'service']);

    $selling = batchSell([
        [
            'product_id' => $product->id,
            'qty' => 1,
            'price_unit_id' => $box->id,
        ],
        [
            'product_id' => $product->id,
            'qty' => 5,
        ],
        [
            'product_id' => $nonStock->id,
            'qty' => 3,
        ],
        [
            'product_id' => $service->id,
            'qty' => 2,
        ],
    ]);

    expect($selling->sellingDetails()->orderBy('id')->pluck('cost')->map(fn ($cost) => (float) $cost)->all())->toBe([
        10000.0,
        6500.0,
        2100.0,
        600.0,
    ])
        ->and((float) $selling->fresh()->total_cost)->toBe(19200.0)
        ->and($product->fresh()->stock)->toBe(17.0);
});

test('a product without batches costs what the product costs', function () {
    $product = batchProduct(5, 4000);
    $product->stocks()->delete();

    $selling = batchSell([
        [
            'product_id' => $product->id,
            'qty' => 2,
        ],
    ]);

    expect((float) $selling->fresh()->total_cost)->toBe(8000.0);
});

test('switching stock tracking off and on again keeps the stock', function (string $door) {
    $product = batchProduct(7, 5000);
    $toggle = fn (Product $product) => $door === 'panel'
        ? ProductResource::toggleProductNonStock($product)
        : $product->update([
            'is_non_stock' => ! $product->is_non_stock,
            'stock' => 0,
        ]);

    $toggle($product->fresh());
    expect($product->fresh()->stock)->toBe(0.0);

    $toggle($product->fresh());
    expect($product->fresh()->stock)->toBe(7.0);
})->with([
    'panel',
    'model',
]);

test('an opname finds units of a product that has no batch', function () {
    $product = batchProduct(0, 4000);
    $product->stocks()->delete();
    $opname = (new StockOpnameService)->create([
        'number' => 'SO-1',
        'pic' => 'Owner',
        'date' => now(),
        'status' => StockOpnameStatus::pending,
    ]);
    $opname->stockOpnameItems()->create([
        'product_id' => $product->id,
        'adjustment_type' => 'lost',
        'current_stock' => 0,
        'actual_stock' => 6,
        'missing_stock' => -6,
    ]);

    (new StockOpnameService)->updateStatus(StockOpname::findOrFail($opname->id), StockOpnameStatus::approved);

    $batch = $product->stocks()->sole();
    expect($product->fresh()->stock)->toBe(6.0)
        ->and($batch->stock)->toBe(6.0)
        ->and($batch->initial_price)->toBe(4000.0);

    batchSell([
        [
            'product_id' => $product->id,
            'qty' => 1,
        ],
    ]);
    expect($product->fresh()->stock)->toBe(5.0);
});

test('a stock entered while tracking is switched on is kept', function () {
    $product = batchProduct(0, 5000, ['is_non_stock' => true]);

    $product->update([
        'is_non_stock' => false,
        'stock' => 20,
    ]);

    expect($product->fresh()->stock)->toBe(20.0);
});
