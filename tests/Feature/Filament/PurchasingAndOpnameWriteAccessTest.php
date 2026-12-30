<?php

use App\Filament\Tenant\Resources\PurchasingResource\Pages\ListPurchasings;
use App\Filament\Tenant\Resources\PurchasingResource\Pages\ViewPurchasing;
use App\Filament\Tenant\Resources\PurchasingResource\RelationManagers\StocksRelationManager;
use App\Filament\Tenant\Resources\StockOpnameResource\Pages\ViewStockOpname;
use App\Filament\Tenant\Resources\StockOpnameResource\RelationManagers\StockOpnameItemsRelationManager;
use App\Models\Company;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Product;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Role;
use App\Models\Tenants\Stock;
use App\Models\Tenants\StockOpname;
use App\Models\Tenants\Supplier;
use App\Models\Tenants\User;
use App\Services\Tenants\StockService;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
    $this->product = Product::factory()->create([
        'initial_price' => 10000,
        'selling_price' => 20000,
        'stock' => 10,
    ]);
});

/**
 * @param  array<int, string>  $permissions
 */
function writeAccessActor(array $permissions): User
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

    return $user;
}

function writeAccessPurchasing(): Purchasing
{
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

function writeAccessOpname(): StockOpname
{
    $opname = StockOpname::create([
        'number' => 'SO-1',
        'pic' => 'Staff',
        'date' => now(),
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

function writeAccessManager(string $manager, Purchasing|StockOpname $owner)
{
    return Livewire::test($manager, [
        'ownerRecord' => $owner,
        'pageClass' => $owner instanceof Purchasing ? ViewPurchasing::class : ViewStockOpname::class,
    ]);
}

test('a read-only user cannot write purchasing details', function () {
    writeAccessActor(['read purchasing']);
    $purchasing = writeAccessPurchasing();
    $stock = $purchasing->stocks()->firstOrFail();

    foreach (['init_stock', 'initial_price', 'selling_price'] as $column) {
        writeAccessManager(StocksRelationManager::class, $purchasing)
            ->call('updateTableColumnState', $column, (string) $stock->id, '99');
    }

    writeAccessManager(StocksRelationManager::class, $purchasing)
        ->assertTableActionHidden('create')
        ->assertTableActionHidden('delete', $stock);

    Livewire::test(ViewPurchasing::class, ['record' => $purchasing->id])
        ->assertActionHidden('update_status')
        ->call('storeProductUsingBarcode', $this->product->sku)
        ->assertForbidden();

    Livewire::test(ListPurchasings::class)
        ->assertTableActionHidden('set_paid', $purchasing)
        ->assertTableActionHidden('update_status', $purchasing);

    $after = Stock::findOrFail($stock->id);

    expect($after->init_stock)->toBe(4.0)
        ->and($after->initial_price)->toBe(10000.0)
        ->and($after->selling_price)->toBe(20000.0);
});

test('a read-only user cannot write stock opname details', function () {
    writeAccessActor(['read stock opname']);
    $opname = writeAccessOpname();
    $item = $opname->stockOpnameItems()->firstOrFail();

    foreach (['actual_stock' => '1', 'adjustment_type' => 'broken'] as $column => $value) {
        writeAccessManager(StockOpnameItemsRelationManager::class, $opname)
            ->call('updateTableColumnState', $column, (string) $item->id, $value);
    }

    writeAccessManager(StockOpnameItemsRelationManager::class, $opname)
        ->assertTableActionHidden('create')
        ->assertTableActionHidden('edit', $item)
        ->assertTableActionHidden('delete', $item);

    Livewire::test(ViewStockOpname::class, ['record' => $opname->id])
        ->assertActionHidden('update_status')
        ->call('storeProductUsingBarcode', $this->product->sku)
        ->assertForbidden();

    expect($item->fresh()->actual_stock)->toBe(8.0)
        ->and($item->fresh()->adjustment_type)->toBe('lost');
});

test('update permission does not include approval', function (string $feature, string $page) {
    writeAccessActor([
        "read {$feature}",
        "update {$feature}",
    ]);
    $record = $feature === 'purchasing' ? writeAccessPurchasing() : writeAccessOpname();

    Livewire::test($page, ['record' => $record->id])
        ->mountAction('update_status')
        ->setActionData(['status' => 'approved'])
        ->call('callMountedAction')
        ->assertForbidden();
    expect($record->fresh()->status)->toBe('pending');

    Livewire::test($page, ['record' => $record->id])
        ->callAction('update_status', ['status' => 'reviewing']);
    expect($record->fresh()->status)->toBe('reviewing');
})->with([
    'purchasing' => ['purchasing', ViewPurchasing::class],
    'stock opname' => ['stock opname', ViewStockOpname::class],
]);

test('update permission on the purchasing list does not include approval', function () {
    writeAccessActor([
        'read purchasing',
        'update purchasing',
    ]);
    $purchasing = writeAccessPurchasing();

    Livewire::test(ListPurchasings::class)
        ->mountTableAction('update_status', $purchasing)
        ->setTableActionData(['status' => 'approved'])
        ->call('callMountedTableAction')
        ->assertForbidden();

    expect($purchasing->fresh()->status)->toBe('pending');
});

test('an approver without update permission can approve and nothing else', function (string $feature, string $page) {
    writeAccessActor([
        "read {$feature}",
        "approve {$feature}",
    ]);
    $record = $feature === 'purchasing' ? writeAccessPurchasing() : writeAccessOpname();

    Livewire::test($page, ['record' => $record->id])
        ->mountAction('update_status')
        ->setActionData(['status' => 'reviewing'])
        ->call('callMountedAction')
        ->assertForbidden();
    expect($record->fresh()->status)->toBe('pending');

    Livewire::test($page, ['record' => $record->id])
        ->callAction('update_status', ['status' => 'approved']);
    expect($record->fresh()->status)->toBe('approved');
})->with([
    'purchasing' => ['purchasing', ViewPurchasing::class],
    'stock opname' => ['stock opname', ViewStockOpname::class],
]);

test('a user with the update permission can still write', function () {
    writeAccessActor([
        'read purchasing',
        'update purchasing',
        'read stock opname',
        'update stock opname',
    ]);
    $purchasing = writeAccessPurchasing();
    $stock = $purchasing->stocks()->firstOrFail();
    $opname = writeAccessOpname();
    $item = $opname->stockOpnameItems()->firstOrFail();

    writeAccessManager(StocksRelationManager::class, $purchasing)
        ->assertTableActionVisible('create')
        ->call('updateTableColumnState', 'selling_price', (string) $stock->id, '30000');
    writeAccessManager(StockOpnameItemsRelationManager::class, $opname)
        ->assertTableActionVisible('create')
        ->call('updateTableColumnState', 'actual_stock', (string) $item->id, '7');
    Livewire::test(ListPurchasings::class)->callTableAction('set_paid', $purchasing);

    expect($stock->fresh()->selling_price)->toBe(30000.0)
        ->and($item->fresh()->actual_stock)->toBe(7.0)
        ->and((bool) $purchasing->fresh()->payment_status)->toBeTrue();
});
