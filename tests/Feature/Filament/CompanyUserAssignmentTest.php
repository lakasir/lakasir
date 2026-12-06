<?php

use App\Filament\Tenant\Resources\CompanyResource;
use App\Filament\Tenant\Resources\CompanyResource\Pages\EditCompany;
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

function companyUserMemberOf(Company $company, bool $owner = false): User
{
    $user = User::create([
        'name' => 'Kasir',
        'email' => 'kasir.'.uniqid().'@toko.test',
        'password' => bcrypt('password'),
    ]);

    $user->companies()->syncWithoutDetaching([$company->id => ['is_owner' => $owner]]);

    return $user;
}

function companyUserOwnedCompany(User $actor, string $name = 'Toko Kedua'): Company
{
    $company = Company::create(['name' => $name]);

    $actor->companies()->syncWithoutDetaching([$company->id => ['is_owner' => true]]);

    return $company;
}

function companyUserPlainCompany(User $actor, string $name = 'Toko Ketiga'): Company
{
    $company = Company::create(['name' => $name]);

    $actor->companies()->syncWithoutDetaching([$company->id => ['is_owner' => false]]);

    return $company;
}

function companyUserMembership(User $user, Company $company): ?object
{
    return DB::table('user_companies')
        ->where('user_id', $user->id)
        ->where('company_id', $company->id)
        ->first();
}

test('an owner can attach a user of their company to another company they own', function () {
    $actor = User::firstOrFail();
    $current = Company::firstOrFail();
    $target = companyUserOwnedCompany($actor);
    $user = companyUserMemberOf($current);

    Livewire::test(EditCompany::class, ['record' => $target->getKey()])
        ->fillForm(['users' => [(string) $user->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(companyUserMembership($user, $target))->not->toBeNull()
        ->and((bool) companyUserMembership($user, $target)->is_owner)->toBeFalse();
});

test('removing a user detaches that membership only', function () {
    $actor = User::firstOrFail();
    $current = Company::firstOrFail();
    $target = companyUserOwnedCompany($actor);
    $user = companyUserMemberOf($current);
    $user->companies()->syncWithoutDetaching([$target->id]);

    Livewire::test(EditCompany::class, ['record' => $target->getKey()])
        ->fillForm(['users' => []])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(companyUserMembership($user, $target))->toBeNull()
        ->and(companyUserMembership($user, $current))->not->toBeNull();
});

test('an owned membership cannot be removed from the company form', function () {
    $actor = User::firstOrFail();
    $current = Company::firstOrFail();
    $target = companyUserOwnedCompany($actor);
    $user = companyUserMemberOf($current);
    $user->companies()->syncWithoutDetaching([$target->id => ['is_owner' => true]]);

    Livewire::test(EditCompany::class, ['record' => $target->getKey()])
        ->fillForm(['users' => []])
        ->call('save')
        ->assertHasNoFormErrors();

    expect((bool) companyUserMembership($user, $target)->is_owner)->toBeTrue();
});

test('the actor cannot remove themselves from the current company', function () {
    $actor = User::firstOrFail();
    $current = Company::firstOrFail();
    $other = companyUserMemberOf($current);

    $role = Role::create(['name' => 'user admin', 'guard_name' => 'web']);
    $role->givePermissionTo(UserCompanyAssignment::PERMISSION);
    $actor->assignRole($role);

    DB::table('user_companies')
        ->where('user_id', $actor->id)
        ->where('company_id', $current->id)
        ->update(['is_owner' => false]);

    $warnings = app(UserCompanyAssignment::class)->syncMembers($current, [], $actor->fresh());

    expect(companyUserMembership($actor, $current))->not->toBeNull()
        ->and(companyUserMembership($other, $current))->toBeNull()
        ->and($warnings)->toContain('You cannot remove yourself from the current company');
});

test('editing the user list does not reset ownership', function () {
    $actor = User::firstOrFail();
    $current = Company::firstOrFail();
    $target = companyUserOwnedCompany($actor);
    $user = companyUserMemberOf($current);
    $user->companies()->syncWithoutDetaching([$target->id => ['is_owner' => true]]);

    Livewire::test(EditCompany::class, ['record' => $target->getKey()])
        ->fillForm(['users' => [(string) $user->id, (string) $actor->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect((bool) companyUserMembership($user, $target)->is_owner)->toBeTrue();
});

test('a user the actor cannot see cannot be attached through the state', function () {
    $actor = User::firstOrFail();
    $target = companyUserOwnedCompany($actor);
    $outsider = Company::create(['name' => 'Toko Luar']);
    $outsiderUser = companyUserMemberOf($outsider);

    Livewire::test(EditCompany::class, ['record' => $target->getKey()])
        ->fillForm(['users' => [(string) $outsiderUser->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(companyUserMembership($outsiderUser, $target))->toBeNull();
});

test('the service refuses a company the actor cannot assign', function () {
    $actor = User::firstOrFail();
    $current = Company::firstOrFail();
    $plain = companyUserPlainCompany($actor);
    $user = companyUserMemberOf($current);

    $warnings = app(UserCompanyAssignment::class)->syncMembers($plain, [$user->id], $actor);

    expect(companyUserMembership($user, $plain))->toBeNull()
        ->and($warnings)->toBe(['You cannot assign users to this company']);
});

test('the options are the users of the companies the actor may assign', function () {
    $actor = User::firstOrFail();
    $current = Company::firstOrFail();
    $plain = companyUserPlainCompany($actor);
    $member = companyUserMemberOf($current);
    $stranger = companyUserMemberOf($plain);
    $outsider = Company::create(['name' => 'Toko Luar']);
    $outsiderUser = companyUserMemberOf($outsider);

    Livewire::test(EditCompany::class, ['record' => $current->getKey()])
        ->assertFormFieldExists('users', function (Select $field) use ($member, $stranger, $outsiderUser): bool {
            $options = collect($field->getOptions())->keys()->map(fn ($id): int => (int) $id);

            return $options->contains($member->id)
                && ! $options->contains($stranger->id)
                && ! $options->contains($outsiderUser->id);
        });
});

test('the user list is not editable for a company the actor may not assign', function () {
    $actor = User::firstOrFail();
    $current = Company::firstOrFail();
    $plain = companyUserPlainCompany($actor);

    expect(CompanyResource::mayAssignUsers($current))->toBeTrue()
        ->and(CompanyResource::mayAssignUsers($plain))->toBeFalse()
        ->and(CompanyResource::mayAssignUsers(null))->toBeFalse();
});

test('the company form has no ownership field', function () {
    $current = Company::firstOrFail();

    Livewire::test(EditCompany::class, ['record' => $current->getKey()])
        ->assertFormFieldExists('users')
        ->assertFormFieldDoesNotExist('is_owner')
        ->assertFormFieldDoesNotExist('users.is_owner');
});

test('the user form no longer assigns companies', function () {
    $member = companyUserMemberOf(Company::firstOrFail());

    Livewire::test(EditUser::class, ['record' => $member->getKey()])
        ->assertFormFieldDoesNotExist('companies');
});

test('the user table still shows the companies each user belongs to', function () {
    $current = Company::firstOrFail();
    $member = companyUserMemberOf($current);
    $second = companyUserOwnedCompany(User::firstOrFail());
    $member->companies()->syncWithoutDetaching([$second->id]);

    Livewire::test(ListUsers::class)
        ->assertTableColumnExists('companies.name')
        ->assertCanSeeTableRecords([$member]);
});
