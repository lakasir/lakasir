<?php

use App\Constants\PurchasingStatus;
use App\Filament\Tenant\Resources\ProductResource\Pages\ViewProduct;
use App\Filament\Tenant\Resources\ProductResource\RelationManagers\BarcodesRelationManager;
use App\Filament\Tenant\Resources\ProductResource\RelationManagers\PriceUnitsRelationManager;
use App\Filament\Tenant\Resources\ProductResource\RelationManagers\StocksRelationManager;
use App\Models\Company;
use App\Models\Tenants\Product;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Role;
use App\Models\Tenants\Supplier;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
    $this->product = Product::factory()->create([
        'initial_price' => 10000,
        'selling_price' => 20000,
        'stock' => 10,
    ]);
    $this->stock = $this->product->stocks()->firstOrFail();
    $this->unit = $this->product->priceUnits()->create([
        'unit' => 'box',
        'stock' => 2,
        'selling_price' => 35000,
    ]);
});

/**
 * @param  array<int, string>  $permissions
 */
function productDetailActor(array $permissions): void
{
    $user = User::create([
        'name' => 'Staff',
        'email' => uniqid().'@toko.test',
        'password' => bcrypt('password'),
    ]);
    $user->companies()->attach(Company::currentId(), ['is_owner' => false]);
    $role = Role::create([
        'name' => 'role '.uniqid(),
        'guard_name' => 'web',
    ]);
    $role->givePermissionTo($permissions);
    $user->assignRole($role);
    actingAs($user->fresh());
}

function productDetailManager(string $manager)
{
    return Livewire::test($manager, [
        'ownerRecord' => test()->product,
        'pageClass' => ViewProduct::class,
    ]);
}

test('a user who may only read products cannot write stock entries', function () {
    productDetailActor(['read product']);

    productDetailManager(StocksRelationManager::class)
        ->assertTableActionHidden('create')
        ->assertTableActionHidden('edit', $this->stock)
        ->assertTableActionHidden('delete', $this->stock)
        ->assertTableBulkActionHidden('delete');
});

test('a user who may only read products cannot write price units', function () {
    productDetailActor(['read product']);

    productDetailManager(PriceUnitsRelationManager::class)
        ->assertTableActionHidden('create')
        ->assertTableActionHidden('edit', $this->unit)
        ->assertTableActionHidden('delete', $this->unit)
        ->assertTableBulkActionHidden('delete');
});

test('a user who may only read products cannot add a barcode', function () {
    productDetailActor(['read product']);
    $before = $this->product->barcodes()->count();

    Livewire::test(ViewProduct::class, ['record' => $this->product->getRouteKey()])
        ->call('addBarcode', [
            'code' => '8991002100035',
            'type' => 'primary',
        ])
        ->assertForbidden();

    productDetailManager(BarcodesRelationManager::class)
        ->assertTableActionDoesNotExist('create')
        ->assertTableActionDoesNotExist('edit')
        ->assertTableActionDoesNotExist('delete')
        ->assertTableBulkActionDoesNotExist('delete');

    expect($this->product->barcodes()->count())->toBe($before);
});

test('each product stock permission opens only its own action', function (string $permission, array $visible) {
    productDetailActor([
        'read product',
        $permission,
    ]);
    $manager = productDetailManager(StocksRelationManager::class);

    foreach (['create' => null, 'edit' => $this->stock, 'delete' => $this->stock] as $action => $record) {
        in_array($action, $visible, true)
            ? $manager->assertTableActionVisible($action, $record)
            : $manager->assertTableActionHidden($action, $record);
    }

    in_array('delete', $visible, true)
        ? $manager->assertTableBulkActionVisible('delete')
        : $manager->assertTableBulkActionHidden('delete');
})->with([
    ['create product stock', ['create']],
    ['update product stock', ['edit']],
    ['delete product stock', ['delete']],
]);

test('update product covers price units and barcodes', function () {
    productDetailActor([
        'read product',
        'update product',
    ]);

    productDetailManager(PriceUnitsRelationManager::class)
        ->assertTableActionVisible('create')
        ->assertTableActionVisible('delete', $this->unit)
        ->assertTableBulkActionVisible('delete')
        ->callTableAction('edit', $this->unit, ['selling_price' => 36000])
        ->assertHasNoTableActionErrors();
    Livewire::test(ViewProduct::class, ['record' => $this->product->getRouteKey()])
        ->call('addBarcode', [
            'code' => '8991002100035',
            'type' => 'primary',
        ]);

    expect((float) $this->unit->fresh()->selling_price)->toBe(36000.0)
        ->and($this->product->barcodes()->where('code', '8991002100035')->exists())->toBeTrue();
});

test('only a user who may update products can activate or deactivate one', function () {
    productDetailActor(['read product']);
    $shown = (bool) $this->product->fresh()->show;

    Livewire::test(ViewProduct::class, ['record' => $this->product->getRouteKey()])
        ->call('toggleShow')
        ->assertForbidden();

    expect((bool) $this->product->fresh()->show)->toBe($shown);

    productDetailActor([
        'read product',
        'update product',
    ]);

    Livewire::test(ViewProduct::class, ['record' => $this->product->getRouteKey()])
        ->call('toggleShow');

    expect((bool) $this->product->fresh()->show)->toBe(! $shown);
});

test('the product state helpers cannot be called from the browser', function (string $method) {
    productDetailActor(['read product']);
    $before = $this->product->fresh()->only(['show', 'is_non_stock', 'stock']);

    try {
        Livewire::test(ViewProduct::class, ['record' => $this->product->getRouteKey()])
            ->call($method, $this->product->getKey());
    } catch (Throwable) {
    }

    expect($this->product->fresh()->only(['show', 'is_non_stock', 'stock']))->toEqual($before);
})->with([
    'toggleProductVisibility',
    'toggleProductNonStock',
]);

test('a batch of an approved purchase cannot be edited or deleted on the product', function () {
    $purchasing = Purchasing::create([
        'supplier_id' => Supplier::create(['name' => 'Supplier'])->id,
        'number' => 'PO-1',
        'date' => now(),
        'due_date' => now(),
        'status' => PurchasingStatus::approved,
        'total_initial_price' => 0,
        'total_selling_price' => 0,
    ]);
    $this->stock->purchasing()->associate($purchasing)->save();
    productDetailActor([
        'read product',
        'update product stock',
        'delete product stock',
    ]);

    productDetailManager(StocksRelationManager::class)
        ->assertTableActionHidden('edit', $this->stock)
        ->assertTableActionHidden('delete', $this->stock)
        ->callTableBulkAction('delete', [$this->stock]);
    deleteJson("/api/master/product/{$this->product->id}/stock/{$this->stock->id}")->assertForbidden();

    expect($this->stock->fresh())->not->toBeNull();
});
