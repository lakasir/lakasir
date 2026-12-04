<?php

use App\Filament\Tenant\Resources\UserResource\Pages\EditUser;
use App\Filament\Tenant\Resources\UserResource\Pages\ListUsers;
use App\Models\Company;
use App\Models\Tenants\Role;
use App\Models\Tenants\User;
use App\Services\UserCompanyAssignment;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    actingAs(User::firstOrFail());
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
});

function memberOf(Company $company, bool $owner = false): User
{
    $user = User::create([
        'name' => 'Kasir',
        'email' => 'kasir.'.uniqid().'@toko.test',
        'password' => bcrypt('password'),
    ]);

    $user->companies()->syncWithoutDetaching([$company->id => ['is_owner' => $owner]]);

    return $user;
}

function ownedCompany(User $actor, string $name = 'Toko Kedua'): Company
{
    $company = Company::create(['name' => $name]);

    $actor->companies()->syncWithoutDetaching([$company->id => ['is_owner' => true]]);

    return $company;
}

function plainCompany(User $actor, string $name = 'Toko Ketiga'): Company
{
    $company = Company::create(['name' => $name]);

    $actor->companies()->syncWithoutDetaching([$company->id => ['is_owner' => false]]);

    return $company;
}

function delegatedCompany(User $actor, string $name = 'Toko Delegasi'): Company
{
    $company = plainCompany($actor, $name);
    $previous = Company::getCurrent();

    $company->makeCurrent();

    $role = Role::create(['name' => 'admin', 'guard_name' => 'web']);
    $role->givePermissionTo(UserCompanyAssignment::PERMISSION);
    $actor->assignRole($role);

    $previous ? $previous->makeCurrent() : Company::forgetCurrent();

    return $company;
}

function membership(User $user, Company $company): ?object
{
    return DB::table('user_companies')
        ->where('user_id', $user->id)
        ->where('company_id', $company->id)
        ->first();
}

test('an owner can attach a company without granting ownership', function () {
    $actor = User::firstOrFail();
    $current = Company::firstOrFail();
    $other = ownedCompany($actor);
    $member = memberOf($current);

    Livewire::test(EditUser::class, ['record' => $member->getKey()])
        ->fillForm(['companies' => [(string) $current->id, (string) $other->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(membership($member, $other))->not->toBeNull()
        ->and((bool) membership($member, $other)->is_owner)->toBeFalse();
});

test('a delegated member can attach a company they hold the assign permission in', function () {
    $actor = User::firstOrFail();
    $current = Company::firstOrFail();
    $delegated = delegatedCompany($actor);
    $member = memberOf($current);

    Livewire::test(EditUser::class, ['record' => $member->getKey()])
        ->fillForm(['companies' => [(string) $current->id, (string) $delegated->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(membership($member, $delegated))->not->toBeNull();
});

test('a plain membership does not allow assigning that company', function () {
    $actor = User::firstOrFail();
    $current = Company::firstOrFail();
    $plain = plainCompany($actor);
    $member = memberOf($current);

    Livewire::test(EditUser::class, ['record' => $member->getKey()])
        ->fillForm(['companies' => [(string) $current->id, (string) $plain->id]])
        ->call('save');

    expect(membership($member, $plain))->toBeNull();
});

test('removing a membership leaves the other memberships untouched', function () {
    $actor = User::firstOrFail();
    $current = Company::firstOrFail();
    $second = ownedCompany($actor);
    $member = memberOf($current);
    $member->companies()->syncWithoutDetaching([$second->id => ['is_owner' => true]]);

    Livewire::test(EditUser::class, ['record' => $member->getKey()])
        ->fillForm(['companies' => [(string) $second->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(membership($member, $current))->toBeNull()
        ->and((bool) membership($member, $second)->is_owner)->toBeTrue();
});

test('editing memberships does not reset ownership', function () {
    $actor = User::firstOrFail();
    $current = Company::firstOrFail();
    $second = ownedCompany($actor);
    $member = memberOf($current);
    $member->companies()->syncWithoutDetaching([$second->id => ['is_owner' => true]]);

    Livewire::test(EditUser::class, ['record' => $member->getKey()])
        ->fillForm(['companies' => [(string) $current->id, (string) $second->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect((bool) membership($member, $second)->is_owner)->toBeTrue()
        ->and(membership($member, $current))->not->toBeNull();
});

test('an owned company cannot be detached from its owner', function () {
    $actor = User::firstOrFail();
    $current = Company::firstOrFail();
    $second = ownedCompany($actor);
    $member = memberOf($current);
    $member->companies()->syncWithoutDetaching([$second->id => ['is_owner' => true]]);

    Livewire::test(EditUser::class, ['record' => $member->getKey()])
        ->fillForm(['companies' => [(string) $current->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect((bool) membership($member, $second)->is_owner)->toBeTrue();
});

test('a user cannot remove themselves from the current company', function () {
    $current = Company::firstOrFail();
    $me = memberOf($current);
    $me->assignRole('admin');
    $second = ownedCompany($me);
    actingAs($me);

    Livewire::test(EditUser::class, ['record' => $me->getKey()])
        ->fillForm(['companies' => [(string) $second->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(membership($me, $current))->not->toBeNull();
});

test('a company outside the actor memberships cannot be attached', function () {
    $current = Company::firstOrFail();
    $outsider = Company::create(['name' => 'Toko Luar']);
    $member = memberOf($current);

    Livewire::test(EditUser::class, ['record' => $member->getKey()])
        ->fillForm(['companies' => [(string) $current->id, (string) $outsider->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(membership($member, $outsider))->toBeNull();
});

test('the options are the companies the actor may assign, not every membership', function () {
    $actor = User::firstOrFail();
    $current = Company::firstOrFail();
    $plain = plainCompany($actor);
    $delegated = delegatedCompany($actor);
    $outsider = Company::create(['name' => 'Toko Luar']);
    $member = memberOf($current);

    Livewire::test(EditUser::class, ['record' => $member->getKey()])
        ->assertFormFieldExists('companies', function (Select $field) use ($current, $plain, $delegated, $outsider): bool {
            $options = collect($field->getOptions())->keys()->map(fn ($id): int => (int) $id);

            return $options->contains($current->id)
                && $options->contains($delegated->id)
                && $options->doesntContain($plain->id)
                && $options->doesntContain($outsider->id);
        });
});

test('the field is hidden when the actor cannot assign any company', function () {
    $current = Company::firstOrFail();
    $me = memberOf($current);

    $role = Role::create(['name' => 'user admin', 'guard_name' => 'web']);
    $role->givePermissionTo(['read user', 'update user']);
    $me->assignRole($role);
    actingAs($me);

    Livewire::test(EditUser::class, ['record' => memberOf($current)->getKey()])
        ->assertFormFieldDoesNotExist('companies');
});

test('the user table shows the companies each user belongs to', function () {
    $current = Company::firstOrFail();
    $member = memberOf($current);
    $second = ownedCompany(User::firstOrFail());
    $member->companies()->syncWithoutDetaching([$second->id]);

    Livewire::test(ListUsers::class)
        ->assertTableColumnExists('companies.name')
        ->assertCanSeeTableRecords([$member]);
});

test('the user form has no ownership field', function () {
    $member = memberOf(Company::firstOrFail());

    Livewire::test(EditUser::class, ['record' => $member->getKey()])
        ->assertFormFieldExists('companies')
        ->assertFormFieldDoesNotExist('is_owner')
        ->assertFormFieldDoesNotExist('companies.is_owner');
});
