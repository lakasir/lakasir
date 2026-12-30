<?php

use App\Features\Role as RoleFeature;
use App\Filament\Tenant\Resources\CompanyResource\Pages\EditCompany;
use App\Filament\Tenant\Resources\RoleResource\Pages\CreateRole;
use App\Filament\Tenant\Resources\RoleResource\Pages\EditRole;
use App\Filament\Tenant\Resources\RoleResource\Pages\ListRoles;
use App\Filament\Tenant\Resources\UserResource\Pages\CreateUser;
use App\Filament\Tenant\Resources\UserResource\Pages\EditUser;
use App\Models\Company;
use App\Models\Tenants\Role;
use App\Models\Tenants\User;
use App\Services\RoleAssignment;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Feature::activate(RoleFeature::class);
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
    $this->manager = assignmentRole('manager', [
        'read user',
        'create user',
        'update user',
        'read role',
        'create role',
        'update role',
        'delete role',
        'read product',
    ]);
    $this->cashier = assignmentRole('kasir', ['read product']);
    $this->seller = assignmentRole('penjual', [
        'read product',
        'create selling',
    ]);
    $this->admin = Role::where('name', 'admin')->sole();
    $this->actor = assignmentUser('manager@toko.test', $this->manager);
    $this->target = assignmentUser('staff@toko.test', $this->cashier);
    actingAs($this->actor);
});

/**
 * @param  array<int, string>  $permissions
 */
function assignmentRole(string $name, array $permissions): Role
{
    $role = Role::create([
        'name' => $name,
        'guard_name' => 'web',
    ]);

    return $role->givePermissionTo($permissions);
}

function assignmentUser(string $email, ?Role $role = null, bool $owner = false): User
{
    $user = User::factory()->create(['email' => $email]);
    $user->companies()->attach(Company::currentId(), ['is_owner' => $owner]);
    if ($role) {
        $user->assignRole($role);
    }

    return $user->fresh();
}

function permissionId(string $name, string $guard = 'web'): string
{
    return (string) Permission::where('name', $name)->where('guard_name', $guard)->sole()->id;
}

test('a member assigns only a role whose permissions they all have', function () {
    foreach ([
        $this->admin,
        $this->seller,
    ] as $role) {
        Livewire::test(EditUser::class, ['record' => $this->target->id])
            ->fillForm(['roles' => $role->id])
            ->call('save')
            ->assertHasFormErrors(['roles']);
    }
    expect($this->target->fresh()->getRoleNames()->all())->toBe(['kasir']);

    Livewire::test(EditUser::class, ['record' => $this->target->id])
        ->fillForm(['roles' => $this->manager->id])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($this->target->fresh()->getRoleNames()->all())->toBe(['manager']);
});

test('a new user does not get admin from a member', function () {
    $user = fn (string $email): array => [
        'name' => 'Baru',
        'email' => $email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ];

    Livewire::test(CreateUser::class)
        ->assertFormSet(['roles' => null])
        ->fillForm([
            ...$user('baru@toko.test'),
            'roles' => $this->admin->id,
        ])
        ->call('create')
        ->assertHasFormErrors(['roles']);
    expect(User::where('email', 'baru@toko.test')->exists())->toBeFalse();

    Livewire::test(CreateUser::class)
        ->fillForm([
            ...$user('baru@toko.test'),
            'roles' => $this->cashier->id,
        ])
        ->call('create')
        ->assertHasNoFormErrors();
    expect(User::where('email', 'baru@toko.test')->sole()->getRoleNames()->all())->toBe(['kasir']);
});

test('nobody changes their own role', function () {
    $service = app(RoleAssignment::class);
    $owner = User::firstOrFail();

    foreach ([
        $this->actor,
        $owner,
    ] as $user) {
        expect(fn () => $service->assign($user, $user, [$this->cashier->id]))->toThrow(ValidationException::class);
    }

    Livewire::test(EditUser::class, ['record' => $this->actor->id])
        ->fillForm(['roles' => $this->cashier->id])
        ->call('save');
    expect($this->actor->fresh()->getRoleNames()->all())->toBe(['manager'])
        ->and($owner->fresh()->getRoleNames()->all())->toBe(['admin']);
});

test('a member with a stronger role keeps it, and the rest of the account can still be saved', function () {
    $this->target->syncRoles([$this->admin->id]);

    Livewire::test(EditUser::class, ['record' => $this->target->id])
        ->assertFormFieldIsDisabled('roles')
        ->fillForm(['name' => 'Ganti'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->target->fresh())->name->toBe('Ganti')
        ->and($this->target->fresh()->getRoleNames()->all())->toBe(['admin'])
        ->and(fn () => app(RoleAssignment::class)->assign($this->actor, $this->target->fresh(), []))->toThrow(ValidationException::class);
});

test('the owner assigns every role', function () {
    actingAs(User::firstOrFail());

    Livewire::test(EditUser::class, ['record' => $this->target->id])
        ->fillForm(['roles' => $this->admin->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->target->fresh()->getRoleNames()->all())->toBe(['admin']);
});

test('a role gets only permissions its editor has and keeps the others', function () {
    $foreign = permissionId('create selling');
    $mobile = permissionId('read product', 'sanctum');

    Livewire::test(EditRole::class, ['record' => $this->seller->id])
        ->fillForm(['webPermissions' => [
            permissionId('read user'),
            permissionId('delete user'),
        ]])
        ->call('save')
        ->assertHasFormErrors(['webPermissions.1']);

    Livewire::test(EditRole::class, ['record' => $this->seller->id])
        ->fillForm(['mobilePermissions' => [$mobile]])
        ->call('save')
        ->assertHasFormErrors(['mobilePermissions.0']);

    Livewire::test(EditRole::class, ['record' => $this->seller->id])
        ->assertFormSet(['webPermissions' => [permissionId('read product')]])
        ->fillForm(['webPermissions' => [permissionId('read user')]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->seller->webPermissions()->pluck('permissions.id')->map(fn ($id) => (string) $id)->sort()->values()->all())
        ->toBe(collect([
            $foreign,
            permissionId('read user'),
        ])->sort()->values()->all());

    Livewire::test(CreateRole::class)
        ->fillForm([
            'name' => 'super',
            'webPermissions' => [permissionId('delete user')],
        ])
        ->call('create')
        ->assertHasFormErrors(['webPermissions.0']);
});

test('a member cannot edit their own role or delete a stronger one', function () {
    Livewire::test(EditRole::class, ['record' => $this->manager->id])->assertForbidden();

    Livewire::test(ListRoles::class)->callTableBulkAction('delete', [
        $this->manager,
        $this->seller,
        $this->admin,
        $this->cashier,
    ]);

    expect(Role::orderBy('id')->pluck('name')->all())->toBe([
        'admin',
        'manager',
        'penjual',
    ]);
});

test('an owner edits every role, also the one they have', function () {
    actingAs(User::firstOrFail());

    Livewire::test(EditRole::class, ['record' => $this->admin->id])
        ->fillForm(['name' => 'admin'])
        ->call('save')
        ->assertHasNoFormErrors();
});

test('the only active shop of an owner stays enabled', function () {
    $owner = User::firstOrFail();
    $shop = Company::getCurrent();
    $second = Company::create(['name' => 'Toko B']);
    $owner->companies()->attach($second->id, ['is_owner' => false]);
    $delegate = assignmentUser('delegate@toko.test', assignmentRole('delegate', ['assign user']));
    $disable = fn (Company $company) => Livewire::test(EditCompany::class, ['record' => $company->id])
        ->fillForm(['enabled' => false])
        ->call('save');

    foreach ([
        $owner,
        $delegate,
    ] as $user) {
        actingAs($user);
        $disable($shop)->assertHasFormErrors(['enabled']);
        expect($shop->fresh()->enabled)->toBeTrue();
    }

    actingAs($owner);
    $owner->companies()->updateExistingPivot($second->id, ['is_owner' => true]);
    $disable($second)->assertHasNoFormErrors();
    $disable($shop)->assertHasFormErrors(['enabled']);

    $second->update(['enabled' => true]);
    $disable($shop)->assertHasNoFormErrors();
    expect($shop->fresh()->enabled)->toBeFalse();
});
