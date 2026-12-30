<?php

use App\Filament\Tenant\Resources\CompanyResource\Pages\EditCompany;
use App\Filament\Tenant\Resources\CompanyResource\Pages\ListCompanies;
use App\Filament\Tenant\Resources\UserResource\Pages\CreateUser;
use App\Filament\Tenant\Resources\UserResource\Pages\EditUser;
use App\Filament\Tenant\Resources\UserResource\Pages\ListUsers;
use App\Models\Company;
use App\Models\Tenants\Role;
use App\Models\Tenants\User;
use App\Services\Tenants\AboutService;
use App\Services\UserCompanyAssignment;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\Exceptions\RoleDoesNotExist;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    $this->shop = Company::firstOrFail();
    $this->other = Company::create(['name' => 'Toko B']);
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
});

/**
 * @param  array<int, bool>  $shops  is_owner by company id
 */
function controlUser(string $email, array $shops): User
{
    $user = User::create([
        'name' => $email,
        'email' => $email,
        'password' => bcrypt('old-password'),
    ]);

    foreach ($shops as $companyId => $isOwner) {
        $user->companies()->attach($companyId, ['is_owner' => $isOwner]);
    }

    return $user;
}

/**
 * @param  array<int, string>  $permissions
 */
function controlGrant(User $user, Company $company, array $permissions): User
{
    $previous = Company::getCurrent();
    $company->makeCurrent();

    $role = Role::create([
        'name' => 'role '.uniqid(),
        'guard_name' => 'web',
    ]);
    $role->givePermissionTo($permissions);
    $user->unsetRelation('roles')->assignRole($role);

    $previous->makeCurrent();

    return $user->fresh();
}

function controlEdit(User $target, array $state)
{
    return Livewire::test(EditUser::class, ['record' => $target->getKey()])
        ->fillForm($state)
        ->call('save');
}

test('update user does not reach the account of the owner of another shop', function () {
    $actor = controlGrant(controlUser('actor@a.test', [$this->shop->id => false]), $this->shop, [
        'read user',
        'update user',
    ]);
    $target = controlUser('owner@b.test', [
        $this->shop->id => false,
        $this->other->id => true,
    ]);
    $role = Role::create([
        'name' => 'kasir',
        'guard_name' => 'web',
    ]);
    actingAs($actor);

    controlEdit($target, [
        'name' => 'Hacked',
        'email' => 'hacked@a.test',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
        'roles' => $role->id,
    ])->assertHasNoFormErrors();

    $target = $target->fresh();

    expect($target->name)->toBe('owner@b.test')
        ->and($target->email)->toBe('owner@b.test')
        ->and(Hash::check('old-password', $target->password))->toBeTrue()
        ->and($target->getRoleNames()->all())->toBe(['kasir']);
});

test('even the owner of this shop cannot change an account shared with a shop of somebody else', function () {
    $target = controlUser('shared@b.test', [
        $this->shop->id => false,
        $this->other->id => false,
    ]);
    actingAs(User::firstOrFail());

    controlEdit($target, [
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ]);

    expect(Hash::check('old-password', $target->fresh()->password))->toBeTrue();
});

test('an account is editable when the actor may update users in every shop it belongs to', function () {
    $actor = User::firstOrFail();
    $actor->companies()->attach($this->other->id, ['is_owner' => true]);
    $single = controlUser('single@a.test', [$this->shop->id => false]);
    $shared = controlUser('shared@b.test', [
        $this->shop->id => false,
        $this->other->id => false,
    ]);
    actingAs($actor);

    foreach ([$single, $shared] as $index => $target) {
        controlEdit($target, [
            'email' => "changed{$index}@a.test",
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertHasNoFormErrors();

        expect($target->fresh()->email)->toBe("changed{$index}@a.test")
            ->and(Hash::check('new-password', $target->fresh()->password))->toBeTrue();
    }
});

test('a user who is not in this shop cannot be opened by id', function () {
    $target = controlUser('outsider@b.test', [$this->other->id => false]);
    actingAs(User::firstOrFail());

    Livewire::test(EditUser::class, ['record' => $target->getKey()])->assertForbidden();
});

test('an account shared with a shop of somebody else cannot be deleted', function () {
    $actor = User::firstOrFail();
    $shared = controlUser('shared@b.test', [
        $this->shop->id => false,
        $this->other->id => false,
    ]);
    $single = controlUser('single@a.test', [$this->shop->id => false]);
    actingAs($actor);

    expect($actor->can('delete', $shared))->toBeFalse()
        ->and($actor->can('delete', $single))->toBeTrue();

    Livewire::test(ListUsers::class)->callTableBulkAction('delete', [
        $shared,
        $single,
    ]);

    expect($shared->fresh()->trashed())->toBeFalse()
        ->and($single->fresh()->trashed())->toBeTrue();
});

test('bulk delete and restore need the delete user permission', function () {
    $actor = controlGrant(controlUser('reader@a.test', [$this->shop->id => false]), $this->shop, ['read user']);
    $target = controlUser('single@a.test', [$this->shop->id => false]);
    $deleted = controlUser('deleted@a.test', [$this->shop->id => false]);
    $deleted->delete();
    actingAs($actor);

    Livewire::test(ListUsers::class)
        ->assertTableBulkActionHidden('delete')
        ->filterTable('trashed', true)
        ->assertTableActionHidden('restore', $deleted);

    expect($target->fresh()->trashed())->toBeFalse();
});

test('a user cannot be created on the email of an existing account', function () {
    $target = controlUser('owner@b.test', [$this->other->id => true]);
    actingAs(User::firstOrFail());

    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Copy',
            'email' => 'owner@b.test',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->call('create')
        ->assertHasFormErrors(['email']);

    expect($target->fresh()->companies()->pluck('companies.id')->all())->toBe([$this->other->id])
        ->and(Hash::check('old-password', $target->fresh()->password))->toBeTrue();
});

test('the shop profile does not rename an owner who also has another shop', function () {
    $owner = User::firstOrFail();
    $owner->update(['name' => 'Owner']);
    $actor = controlGrant(controlUser('actor@a.test', [$this->shop->id => false]), $this->shop, ['update about']);
    actingAs($actor);
    $about = [
        'shop_name' => 'Toko A',
        'business_type' => 'retail',
    ];

    (new AboutService)->createOrUpdate($about + ['owner_name' => 'Single shop']);
    expect($owner->fresh()->name)->toBe('Single shop');

    $owner->companies()->attach($this->other->id, ['is_owner' => true]);
    (new AboutService)->createOrUpdate($about + ['owner_name' => 'Hacked']);
    expect($owner->fresh()->name)->toBe('Single shop');

    actingAs($owner);
    (new AboutService)->createOrUpdate($about + ['owner_name' => 'Own name']);
    expect($owner->fresh()->name)->toBe('Own name');
});

test('a shop is only edited by someone who controls that shop', function (bool $isMember) {
    $actor = User::firstOrFail();

    if ($isMember) {
        $actor->companies()->attach($this->other->id, ['is_owner' => false]);
    }

    actingAs($actor);

    Livewire::test(EditCompany::class, ['record' => $this->other->getKey()])->assertForbidden();

    expect($actor->can('update', $this->other))->toBeFalse()
        ->and($actor->can('delete', $this->other))->toBeFalse();
})->with([
    'plain member' => true,
    'not a member' => false,
]);

test('the shop list offers edit only for shops the actor controls', function () {
    $actor = User::firstOrFail();
    $actor->companies()->attach($this->other->id, ['is_owner' => false]);
    actingAs($actor);

    Livewire::test(ListCompanies::class)
        ->assertTableActionVisible('edit', $this->shop)
        ->assertTableActionHidden('edit', $this->other);
});

test('an owner and a delegated member can still rename and disable their shop', function () {
    $owner = User::firstOrFail();
    $owner->companies()->attach($this->other->id, ['is_owner' => true]);
    $delegate = controlGrant(
        controlUser('delegate@a.test', [$this->shop->id => false]),
        $this->shop,
        [UserCompanyAssignment::PERMISSION],
    );

    actingAs($owner);
    Livewire::test(EditCompany::class, ['record' => $this->other->getKey()])
        ->fillForm([
            'name' => 'Renamed B',
            'enabled' => false,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    actingAs($delegate);
    Livewire::test(EditCompany::class, ['record' => $this->shop->getKey()])
        ->fillForm(['name' => 'Renamed A'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->other->fresh()->name)->toBe('Renamed B')
        ->and($this->other->fresh()->enabled)->toBeFalse()
        ->and($this->shop->fresh()->name)->toBe('Renamed A');
});

test('a removed member loses control even though the old role row is still there', function () {
    $actor = controlUser('former@a.test', [$this->other->id => false]);
    $actor = controlGrant($actor, $this->other, [UserCompanyAssignment::PERMISSION]);
    $service = app(UserCompanyAssignment::class);

    expect($service->mayAssign($actor, $this->other))->toBeTrue();

    $actor->companies()->detach($this->other->id);

    expect($service->mayAssign($actor->fresh(), $this->other))->toBeFalse();
});

test('a role of another shop cannot be assigned', function () {
    $target = controlUser('single@a.test', [$this->shop->id => false]);
    $this->other->makeCurrent();
    $foreign = Role::create([
        'name' => 'foreign',
        'guard_name' => 'web',
    ]);
    $this->shop->makeCurrent();
    actingAs(User::firstOrFail());

    expect(fn () => controlEdit($target, ['roles' => $foreign->id]))->toThrow(RoleDoesNotExist::class)
        ->and(DB::table('model_has_roles')->where('role_id', $foreign->id)->exists())->toBeFalse();
});
