<?php

use App\Features\Supplier as SupplierFeature;
use App\Livewire\App\Suppliers\Form;
use App\Livewire\App\Suppliers\Index;
use App\Livewire\App\Suppliers\Show;
use App\Models\Tenants\Supplier;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Feature::activate(SupplierFeature::class);
});

test('the supplier list renders, counts purchases and searches', function () {
    actingAs(purchasingLaneOwner());
    $beras = Supplier::create([
        'name' => 'Toko Beras',
        'phone_number' => '081111111111',
    ]);
    Supplier::create([
        'name' => 'Toko Gula',
        'phone_number' => '082222222222',
    ]);
    purchasingLanePurchasing(['supplier' => $beras]);

    get(route('app.suppliers.index'))->assertOk()->assertSee('Toko Beras')->assertSee('1 purchase');

    Livewire::test(Index::class)
        ->set('search', 'Gula')
        ->assertSee('Toko Gula')
        ->assertDontSee('Toko Beras');
});

test('the supplier screens are forbidden without read supplier', function () {
    actingAs(purchasingLaneUser());
    $supplier = Supplier::create([
        'name' => 'Toko A',
        'phone_number' => '081111111111',
    ]);

    get(route('app.suppliers.index'))->assertForbidden();
    get(route('app.suppliers.show', ['record' => $supplier->id]))->assertForbidden();
    get(route('app.suppliers.create'))->assertForbidden();
});

test('the supplier screens are forbidden while the feature is off', function () {
    actingAs(purchasingLaneOwner());
    Feature::deactivate(SupplierFeature::class);

    get(route('app.suppliers.index'))->assertForbidden();
});

test('a reader cannot create, edit or delete suppliers', function () {
    actingAs(purchasingLaneUser(permissions: ['read supplier']));
    $supplier = Supplier::create([
        'name' => 'Toko A',
        'phone_number' => '081111111111',
    ]);

    get(route('app.suppliers.show', ['record' => $supplier->id]))->assertOk()
        ->assertDontSee('data-test="supplier-edit"', false)
        ->assertDontSee('data-test="supplier-delete"', false)
        ->assertDontSee('data-test="supplier-purchasings"', false);
    get(route('app.suppliers.create'))->assertForbidden();
    get(route('app.suppliers.edit', ['record' => $supplier->id]))->assertForbidden();

    Livewire::test(Index::class)->call('deleteRecord', $supplier->id)->assertForbidden();
});

test('a supplier is created with validation and then updated', function () {
    actingAs(purchasingLaneOwner());

    Livewire::test(Form::class)
        ->call('save')
        ->assertHasErrors([
            'form.name',
            'form.phone_number',
        ])
        ->set('form.name', 'Toko Kopi')
        ->set('form.phone_number', 'abc')
        ->call('save')
        ->assertHasErrors('form.phone_number')
        ->set('form.phone_number', '081234567890')
        ->set('form.city', 'Bandung')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    $supplier = Supplier::where('name', 'Toko Kopi')->firstOrFail();
    expect($supplier->city)->toBe('Bandung');

    Livewire::test(Form::class, ['record' => $supplier->id])
        ->assertSet('form.name', 'Toko Kopi')
        ->set('form.contact_name', 'Pak Budi')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('app.suppliers.show', ['record' => $supplier->id]));

    expect($supplier->fresh()->contact_name)->toBe('Pak Budi');
});

test('the supplier detail lists its purchasing history', function () {
    actingAs(purchasingLaneOwner());
    $supplier = Supplier::create([
        'name' => 'PT Sumber',
        'phone_number' => '081111111111',
    ]);
    $other = Supplier::create([
        'name' => 'CV Lain',
        'phone_number' => '081111111112',
    ]);
    purchasingLanePurchasing([
        'supplier' => $supplier,
        'number' => 'PO-MINE',
    ]);
    purchasingLanePurchasing([
        'supplier' => $other,
        'number' => 'PO-THEIRS',
    ]);

    get(route('app.suppliers.show', ['record' => $supplier->id]))
        ->assertOk()
        ->assertSee('PO-MINE')
        ->assertDontSee('PO-THEIRS');
});

test('a supplier is soft deleted, listed under deleted and restored', function () {
    actingAs(purchasingLaneOwner());
    $supplier = Supplier::create([
        'name' => 'Toko Hapus',
        'phone_number' => '081111111111',
    ]);

    Livewire::test(Index::class)
        ->call('confirmDelete', $supplier->id, $supplier->name)
        ->assertDispatched('app-confirm')
        ->call('deleteRecord', $supplier->id)
        ->assertDispatched('app-toast')
        ->assertDontSee('Toko Hapus')
        ->set('filters.trashed', 'only')
        ->assertSee('Toko Hapus')
        ->call('restore', $supplier->id)
        ->assertDispatched('app-toast');

    expect(Supplier::find($supplier->id))->not->toBeNull();
});

test('a supplier is deleted from its detail screen', function () {
    actingAs(purchasingLaneOwner());
    $supplier = Supplier::create([
        'name' => 'Toko Detail',
        'phone_number' => '081111111111',
    ]);

    Livewire::test(Show::class, ['record' => $supplier->id])
        ->call('deleteRecord', $supplier->id)
        ->assertRedirect(route('app.suppliers.index'));

    expect(Supplier::find($supplier->id))->toBeNull();
});
