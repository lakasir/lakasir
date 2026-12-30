<?php

use App\Filament\Tenant\Resources\ProductResource\Pages\ViewProduct;
use App\Filament\Tenant\Resources\ProductResource\RelationManagers\StocksRelationManager;
use App\Models\Tenants\Product;
use App\Models\Tenants\Stock;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    actingAs(User::firstOrFail());
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
    $this->product = Product::factory()->create([
        'initial_price' => 1000,
        'selling_price' => 2000,
        'stock' => 5,
    ]);
});

function stockEntries(): Testable
{
    return Livewire::test(StocksRelationManager::class, [
        'ownerRecord' => test()->product,
        'pageClass' => ViewProduct::class,
    ]);
}

test('a new stock entry is always stock in', function (string $type) {
    $entry = [
        'stock' => 3,
        'initial_price' => 1000,
        'selling_price' => 2000,
    ];

    stockEntries()
        ->callTableAction('create', data: [
            ...$entry,
            'type' => $type,
        ])
        ->assertHasTableActionErrors(['type']);
    expect($this->product->stocks()->count())->toBe(1);

    stockEntries()->callTableAction('create', data: $entry)->assertHasNoTableActionErrors();
    expect($this->product->stocks()->latest('id')->first()->type)->toBe('in');
})->with([
    'manufacture',
    'repack',
]);

test('an existing entry keeps its type when it is edited', function (string $type) {
    $stock = Stock::factory()->create([
        'product_id' => $this->product->id,
        'type' => $type,
        'stock' => 4,
        'init_stock' => 4,
        'initial_price' => 1000,
        'selling_price' => 2000,
    ]);

    stockEntries()
        ->assertCanSeeTableRecords([$stock])
        ->mountTableAction('edit', $stock)
        ->assertTableActionDataSet(['type' => $type])
        ->setTableActionData(['selling_price' => 2500])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    expect($stock->fresh())->type->toBe($type)->selling_price->toEqual(2500);

    stockEntries()
        ->callTableAction('edit', $stock, data: ['type' => $type === 'repack' ? 'manufacture' : 'repack'])
        ->assertHasTableActionErrors(['type']);
    expect($stock->fresh()->type)->toBe($type);
})->with([
    'manufacture',
    'repack',
]);
