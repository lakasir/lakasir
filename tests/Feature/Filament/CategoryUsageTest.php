<?php

use App\Filament\Tenant\Resources\CategoryResource\Pages\ListCategories;
use App\Models\Tenants\Category;
use App\Models\Tenants\Product;
use App\Models\Tenants\Selling;
use App\Models\Tenants\SellingDetail;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    actingAs(User::first());
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
});

function categorySelling(bool $paid = true): Selling
{
    $selling = Selling::factory()->create([
        'money_changes' => 0,
        'total_qty' => 1,
        'total_price' => 1000,
        'total_discount_per_item' => 0,
        'discount_price' => 0,
    ]);

    if (! $paid) {
        $selling->is_paid = false;
        $selling->save();
    }

    return $selling;
}

function soldLine(Product $product, Selling $selling, float $qty = 1): SellingDetail
{
    return SellingDetail::create([
        'selling_id' => $selling->getKey(),
        'product_id' => $product->getKey(),
        'price' => $product->selling_price,
        'qty' => $qty,
    ]);
}

test('the sold column counts the units sold of the category products', function () {
    $first = Category::factory()->create(['name' => 'First']);
    $second = Category::factory()->create(['name' => 'Second']);
    $untouched = Category::factory()->create(['name' => 'Untouched']);

    $firstProduct = Product::factory()->create(['category_id' => $first->getKey()]);
    $secondProduct = Product::factory()->create(['category_id' => $second->getKey()]);

    $sharedSale = categorySelling();
    soldLine($firstProduct, $sharedSale);
    soldLine($secondProduct, $sharedSale);

    soldLine($firstProduct, categorySelling(), 2.5);

    soldLine($firstProduct, categorySelling(paid: false));

    Livewire::test(ListCategories::class)
        ->assertTableColumnStateSet('sold_count', 3.5, $first->getKey())
        ->assertTableColumnStateSet('sold_count', 1, $second->getKey())
        ->assertTableColumnStateSet('sold_count', 0, $untouched->getKey())
        ->sortTable('sold_count')
        ->assertCanSeeTableRecords([$untouched, $second, $first], inOrder: true);
});

test('the sold column follows a product that moves to another category', function () {
    $origin = Category::factory()->create(['name' => 'Origin']);
    $destination = Category::factory()->create(['name' => 'Destination']);
    $product = Product::factory()->create(['category_id' => $origin->getKey()]);

    soldLine($product, categorySelling());

    $product->category_id = $destination->getKey();
    $product->save();

    Livewire::test(ListCategories::class)
        ->assertTableColumnStateSet('sold_count', 0, $origin->getKey())
        ->assertTableColumnStateSet('sold_count', 1, $destination->getKey());
});
