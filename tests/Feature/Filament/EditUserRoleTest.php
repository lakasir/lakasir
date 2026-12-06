<?php

use App\Filament\Tenant\Resources\UserResource\Pages\EditUser;
use App\Models\Company;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

function editUserRole(?string $roleId): User
{
    $user = User::create([
        'name' => 'Kasir',
        'email' => 'kasir.role@toko.test',
        'password' => bcrypt('password'),
    ]);
    $user->companies()->syncWithoutDetaching([Company::currentId() => ['is_owner' => false]]);

    actingAs(User::first());
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    Livewire::test(EditUser::class, ['record' => $user->getKey()])
        ->fillForm(['roles' => $roleId])
        ->call('save');

    return $user->fresh();
}

test('the role select saves a role id that arrives as a string', function () {
    $role = Role::firstOrCreate([
        'name' => 'kasir',
        'company_id' => Company::currentId(),
        'guard_name' => 'web',
    ]);
    Role::firstOrCreate([
        'name' => 'supervisor',
        'company_id' => Company::currentId(),
        'guard_name' => 'web',
    ]);

    $user = editUserRole((string) $role->getKey());

    expect($user->getRoleNames()->all())->toBe(['kasir']);
});
