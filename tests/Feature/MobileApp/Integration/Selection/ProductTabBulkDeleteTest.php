<?php

use App\Livewire\App\Products\Show;
use App\Models\Company;
use App\Models\Tenants\Category;
use App\Models\Tenants\Product;
use App\Models\Tenants\User;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

function productTabBulkProduct(): Product
{
    return Product::create([
        'name' => 'Kopi Tubruk',
        'category_id' => Category::firstOrCreate(['name' => 'Minuman'])->id,
        'unit' => 'pcs',
        'stock' => 10,
        'initial_price' => 5000,
        'selling_price' => 8000,
        'type' => 'product',
    ]);
}

test('price units are bulk deleted from the product tab', function () {
    actingAs(User::firstOrFail());
    $product = productTabBulkProduct();
    $dus = $product->priceUnits()->create([
        'unit' => 'Dus',
        'selling_price' => 90000,
        'stock' => 12,
    ]);
    $pak = $product->priceUnits()->create([
        'unit' => 'Pak',
        'selling_price' => 45000,
        'stock' => 6,
    ]);
    $keep = $product->priceUnits()->create([
        'unit' => 'Box',
        'selling_price' => 20000,
        'stock' => 2,
    ]);

    Livewire::test(Show::class, ['record' => $product->id])
        ->set('tab', 'price-units')
        ->call('toggleSelecting')
        ->assertSet('selecting', true)
        ->call('toggleSelected', $dus->id)
        ->call('toggleSelected', $pak->id)
        ->assertSee(__(':count selected', ['count' => 2]))
        ->call('confirmDeleteSelected')
        ->assertDispatched('app-confirm')
        ->call('deleteSelected')
        ->assertSet('selecting', false)
        ->assertDispatched('app-toast');

    expect($product->priceUnits()->pluck('id')->all())->toBe([$keep->id]);
});

test('stock entries are bulk deleted and the product stock is recalculated', function () {
    actingAs(User::firstOrFail());
    $product = productTabBulkProduct();
    $extra = $product->stocks()->create([
        'stock' => 5,
        'init_stock' => 5,
        'initial_price' => 5000,
        'selling_price' => 8000,
        'type' => 'in',
        'date' => now(),
    ]);

    Livewire::test(Show::class, ['record' => $product->id])
        ->set('tab', 'stocks')
        ->call('toggleSelecting')
        ->call('toggleSelected', $extra->id)
        ->call('deleteSelected')
        ->assertDispatched('app-toast');

    expect($product->stocks()->whereKey($extra->id)->exists())->toBeFalse();
});

test('tab selection needs the delete permission', function () {
    $user = User::create([
        'name' => 'Tab',
        'email' => 'tab@toko.test',
        'password' => bcrypt('password'),
    ]);
    $user->companies()->syncWithoutDetaching([Company::currentId() => ['is_owner' => false]]);
    $user->givePermissionTo(['read product']);
    actingAs($user->fresh());
    $product = productTabBulkProduct();

    Livewire::test(Show::class, ['record' => $product->id])
        ->set('tab', 'price-units')
        ->call('toggleSelecting')
        ->assertSet('selecting', false)
        ->call('deleteSelected')
        ->assertForbidden();
});
