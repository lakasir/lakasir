<?php

use App\Filament\Tenant\Resources\SupplierResource\Pages\EditSupplier;
use App\Filament\Tenant\Resources\SupplierResource\Pages\ListSuppliers;
use App\Filament\Tenant\Resources\SupplierResource\RelationManagers\PurchasingsRelationManager;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Supplier;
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

function purchasingFor(Supplier $supplier, string $number): Purchasing
{
    return Purchasing::create([
        'supplier_id' => $supplier->getKey(),
        'number' => $number,
        'date' => now()->toDateString(),
        'due_date' => now()->toDateString(),
        'total_initial_price' => 1000,
        'total_selling_price' => 1500,
        'payment_status' => true,
    ]);
}

test('the supplier edit page offers the purchasing history tab', function () {
    $supplier = Supplier::create(['name' => 'PT Sumber']);

    expect(Livewire::test(EditSupplier::class, ['record' => $supplier->getRouteKey()])
        ->instance()
        ->getRelationManagers())
        ->toContain(PurchasingsRelationManager::class)
        ->and(PurchasingsRelationManager::getTitle($supplier, EditSupplier::class))->toBe('Purchasing History');
});

test('the purchasing history only lists the supplier own purchases', function () {
    $supplier = Supplier::create(['name' => 'PT Sumber']);
    $other = Supplier::create(['name' => 'CV Maju']);
    $mine = [purchasingFor($supplier, 'PO-1'), purchasingFor($supplier, 'PO-2')];
    $theirs = [purchasingFor($other, 'PO-3'), purchasingFor($other, 'PO-4')];

    Livewire::test(PurchasingsRelationManager::class, [
        'ownerRecord' => $supplier,
        'pageClass' => EditSupplier::class,
    ])
        ->assertCanSeeTableRecords($mine)
        ->assertCanNotSeeTableRecords($theirs);
});

test('the supplier table counts its own purchases', function () {
    $supplier = Supplier::create(['name' => 'PT Sumber']);
    $other = Supplier::create(['name' => 'CV Maju']);
    purchasingFor($supplier, 'PO-1');
    purchasingFor($supplier, 'PO-2');
    purchasingFor($other, 'PO-3');

    Livewire::test(ListSuppliers::class)
        ->assertTableColumnStateSet('purchasings_count', 2, $supplier->getKey())
        ->assertTableColumnStateSet('purchasings_count', 1, $other->getKey());
});
