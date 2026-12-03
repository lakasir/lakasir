<?php

use App\Filament\Tenant\Resources\RoleResource;
use App\Filament\Tenant\Resources\RoleResource\Pages\CreateRole;
use App\Filament\Tenant\Resources\RoleResource\Pages\ListRoles;
use App\Models\Company;
use App\Models\Tenants\Role;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

function roleOf(Company $company, string $name = 'kasir'): Role
{
    $company->makeCurrent();

    return Role::create(['name' => $name, 'guard_name' => 'web']);
}

function otherShopRole(string $name = 'kasir'): Role
{
    return roleOf(Company::create(['name' => 'Toko Lain']), $name);
}

beforeEach(function () {
    actingAs(User::firstOrFail());
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
});

test('the role list only shows the current company roles', function () {
    $mine = roleOf(Company::firstOrFail());
    $theirs = otherShopRole();

    Company::firstOrFail()->makeCurrent();

    Livewire::test(ListRoles::class)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$theirs]);
});

test('opening another company role is not found', function () {
    $theirs = otherShopRole();

    Company::firstOrFail()->makeCurrent();

    $this->get(RoleResource::getUrl('edit', ['record' => $theirs]))->assertNotFound();
});

test('a role created in the panel belongs to the current company', function () {
    $company = Company::firstOrFail();

    Livewire::test(CreateRole::class)
        ->fillForm(['name' => 'supervisor'])
        ->call('create')
        ->assertHasNoFormErrors();

    $role = Role::withoutGlobalScopes()->where('name', 'supervisor')->firstOrFail();

    expect($role->company_id)->toBe($company->id);
});
