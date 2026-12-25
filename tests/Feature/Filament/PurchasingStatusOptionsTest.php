<?php

use App\Constants\PurchasingStatus;
use App\Features\Purchasing as PurchasingFeature;
use App\Filament\Tenant\Resources\PurchasingResource;
use App\Filament\Tenant\Resources\PurchasingResource\Pages\ListPurchasings;
use App\Models\Company;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Supplier;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

function purchasingStatusStaff(array $permissions): User
{
    $user = User::create([
        'name' => 'Staff',
        'email' => 'staff-'.uniqid().'@toko.test',
        'password' => bcrypt('password'),
    ]);
    $user->companies()->syncWithoutDetaching([Company::currentId() => ['is_owner' => false]]);
    $user->givePermissionTo($permissions);

    return $user->fresh();
}

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
    Feature::activate(PurchasingFeature::class);
});

test('the approved status is offered only to users who may approve purchasings', function () {
    actingAs(purchasingStatusStaff([
        'read purchasing',
        'update purchasing',
    ]));

    expect(PurchasingResource::statusOptions())->toHaveKeys([
        PurchasingStatus::pending,
        PurchasingStatus::reviewing,
    ])
        ->not->toHaveKey(PurchasingStatus::approved);

    actingAs(purchasingStatusStaff([
        'read purchasing',
        'update purchasing',
        'approve purchasing',
    ]));

    expect(PurchasingResource::statusOptions())->toHaveKey(PurchasingStatus::approved);
});

test('a user without approve purchasing cannot approve through the status action', function () {
    actingAs(purchasingStatusStaff([
        'read purchasing',
        'update purchasing',
    ]));
    $purchasing = Purchasing::create([
        'supplier_id' => Supplier::create(['name' => 'PT Sumber'])->getKey(),
        'number' => 'PO-STATUS',
        'date' => now()->toDateString(),
        'due_date' => now()->toDateString(),
        'total_initial_price' => 0,
        'total_selling_price' => 0,
        'status' => PurchasingStatus::pending,
    ]);

    Livewire::test(ListPurchasings::class)
        ->callTableAction('update_status', $purchasing, ['status' => PurchasingStatus::approved])
        ->assertHasTableActionErrors(['status' => 'in']);

    expect($purchasing->fresh()->status)->toBe(PurchasingStatus::pending);
});
