<?php

use App\Features\ProductInitialPrice;
use App\Features\Purchasing as PurchasingFeature;
use App\Features\Supplier as SupplierFeature;
use App\Livewire\App\Purchasings\Show as PurchasingShow;
use App\Livewire\App\Reports\PurchasingReport;
use App\Livewire\App\Sellings\Show as SellingShow;
use App\Models\Tenants\Category;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Product;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\SecureInitialPrice;
use App\Models\Tenants\Setting;
use App\Models\Tenants\Stock;
use App\Models\Tenants\Supplier;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Feature::activate(ProductInitialPrice::class);
    Feature::activate(PurchasingFeature::class);
    Feature::activate(SupplierFeature::class);
});

function selectionLaneProduct(array $attributes = []): Product
{
    return Product::factory()->create(array_merge([
        'category_id' => Category::factory()->create()->id,
        'name' => 'Sel Kopi',
        'initial_price' => 5000,
        'selling_price' => 8000,
        'stock' => 0,
        'is_non_stock' => false,
        'type' => 'product',
    ], $attributes));
}

function selectionLanePurchasing(): Purchasing
{
    return Purchasing::create([
        'supplier_id' => Supplier::create(['name' => 'Sel PT'])->getKey(),
        'payment_method_id' => PaymentMethod::query()->value('id'),
        'user_id' => selectionLaneOwner()->getKey(),
        'number' => 'PO-SEL-'.uniqid(),
        'date' => now()->toDateString(),
        'due_date' => now()->addWeek()->toDateString(),
        'total_initial_price' => 0,
        'total_selling_price' => 0,
    ]);
}

test('the sale detail cost is masked until the initial price is unlocked', function () {
    actingAs($owner = selectionLaneOwner());
    Setting::set('secure_initial_price_enabled', true);
    SecureInitialPrice::create([
        'user_id' => $owner->id,
        'password' => bcrypt('rahasia'),
    ]);
    $selling = selectionLaneSelling();
    $selling->sellingDetails()->create([
        'product_id' => selectionLaneProduct()->id,
        'qty' => 1,
        'price' => 50000,
        'cost' => 31234,
        'discount_price' => 0,
    ]);

    Livewire::test(SellingShow::class, ['record' => $selling->id])
        ->assertDontSee(price_format(31234))
        ->assertSeeHtml('data-test="initial-price-masked"')
        ->assertSeeHtml('data-test="unlock-initial-price"')
        ->set('initialPricePassword', 'salah')
        ->call('unlockInitialPrice')
        ->assertHasErrors('initialPricePassword')
        ->assertDontSee(price_format(31234))
        ->set('initialPricePassword', 'rahasia')
        ->call('unlockInitialPrice')
        ->assertHasNoErrors()
        ->assertSee(price_format(31234))
        ->assertDontSeeHtml('data-test="initial-price-masked"');
});

test('the sale detail cost shows when the secure initial price setting is off', function () {
    actingAs(selectionLaneOwner());
    $selling = selectionLaneSelling();
    $selling->sellingDetails()->create([
        'product_id' => selectionLaneProduct()->id,
        'qty' => 1,
        'price' => 50000,
        'cost' => 31234,
        'discount_price' => 0,
    ]);

    Livewire::test(SellingShow::class, ['record' => $selling->id])
        ->assertSee(price_format(31234))
        ->assertDontSeeHtml('data-test="initial-price-masked"');
});

test('the purchasing initial prices are masked until unlocked with the login password', function () {
    actingAs(selectionLaneOwner());
    Setting::set('secure_initial_price_enabled', true);
    $purchasing = selectionLanePurchasing();
    $purchasing->forceFill(['total_initial_price' => 43210])->save();
    Stock::create([
        'product_id' => selectionLaneProduct()->id,
        'purchasing_id' => $purchasing->id,
        'init_stock' => 10,
        'stock' => 10,
        'initial_price' => 4321,
        'selling_price' => 8000,
        'date' => now()->toDateString(),
        'type' => 'in',
    ]);

    Livewire::test(PurchasingShow::class, ['record' => $purchasing->id])
        ->assertDontSee(price_format(4321))
        ->assertDontSee(price_format(43210))
        ->assertSeeHtml('data-test="unlock-initial-price"')
        ->set('initialPricePassword', 'password')
        ->call('unlockInitialPrice')
        ->assertHasNoErrors()
        ->assertSee(price_format(4321))
        ->assertSee(price_format(43210));
});

test('a purchasing item added while locked takes the product initial price', function () {
    actingAs(selectionLaneOwner());
    Setting::set('secure_initial_price_enabled', true);
    $purchasing = selectionLanePurchasing();
    $product = selectionLaneProduct([
        'initial_price' => 5000,
        'selling_price' => 8000,
    ]);

    Livewire::test(PurchasingShow::class, ['record' => $purchasing->id])
        ->call('openAddItem')
        ->assertSeeHtml('data-test="purchasing-item-initial-price-locked"')
        ->set('item.product_id', $product->id)
        ->assertSet('item.initial_price', null)
        ->set('item.stock', 2)
        ->set('item.selling_price', 9000)
        ->call('saveItem')
        ->assertHasNoErrors();

    $stock = $purchasing->stocks()->firstOrFail();

    expect((float) $stock->initial_price)->toBe(5000.0)
        ->and((float) $stock->selling_price)->toBe(9000.0);
});

test('the purchasing report masks initial prices and its PDF downloads without the password (masked too, see AuditFindingsTest)', function () {
    actingAs(selectionLaneOwner());
    Setting::set('secure_initial_price_enabled', true);
    $today = now()->toDateString();

    Livewire::test(PurchasingReport::class)
        ->assertSeeHtml('data-test="report-initial-price-locked"')
        ->set('startDate', $today)
        ->set('endDate', $today)
        ->call('downloadPdf')
        ->assertNotDispatched('app-open-sheet')
        ->assertRedirect(route('purchasing-report.generate', [
            'start_date' => $today,
            'end_date' => $today,
        ]));
});
