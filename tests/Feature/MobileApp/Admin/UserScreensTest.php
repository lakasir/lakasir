<?php

use App\Features\Role as RoleFeature;
use App\Features\User as UserFeature;
use App\Livewire\App\Users\Form;
use App\Livewire\App\Users\Index;
use App\Models\Company;
use App\Models\Tenants\Role;
use App\Models\Tenants\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Feature::activate(UserFeature::class);
    Feature::activate(RoleFeature::class);
});

test('the user list shows the shop members except me', function () {
    $owner = adminLaneOwner();
    adminLaneUser([], 'kasir1@toko.test');
    actingAs($owner);

    get(route('app.users.index'))->assertOk()->assertSee('kasir1@toko.test')->assertDontSee('data-test="user-'.$owner->id.'"', false);

    Livewire::test(Index::class)->set('search', 'nobody')->assertDontSee('kasir1@toko.test');
});

test('users are forbidden without read user', function () {
    actingAs(adminLaneUser());

    get(route('app.users.index'))->assertForbidden();
});

test('users are forbidden while the feature is off', function () {
    actingAs(adminLaneOwner());
    Feature::deactivate(UserFeature::class);

    get(route('app.users.index'))->assertForbidden();
});

test('a user is created in the current shop with a role', function () {
    actingAs(adminLaneOwner());
    $role = Role::create([
        'name' => 'kasir',
        'guard_name' => 'web',
    ]);

    Livewire::test(Form::class)
        ->set('form.name', 'Kasir Baru')
        ->set('form.email', 'baru@toko.test')
        ->call('save')
        ->assertHasErrors('form.password')
        ->set('form.password', 'rahasia123')
        ->set('form.password_confirmation', 'beda')
        ->call('save')
        ->assertHasErrors('form.password')
        ->set('form.password_confirmation', 'rahasia123')
        ->set('form.phone', '0812')
        ->set('form.role', (string) $role->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('app.users.index'));

    $user = User::where('email', 'baru@toko.test')->firstOrFail();
    expect(Hash::check('rahasia123', $user->password))->toBeTrue()
        ->and($user->companies()->whereKey(Company::currentId())->exists())->toBeTrue()
        ->and($user->profile->phone)->toBe('0812')
        ->and($user->hasRole('kasir'))->toBeTrue();
});

test('editing keeps the password when left empty and owners cannot be edited', function () {
    $owner = adminLaneOwner();
    $staff = adminLaneUser();
    $hash = $staff->password;
    actingAs($owner);

    Livewire::test(Form::class, ['record' => $staff->id])
        ->assertSet('form.email', 'staff@toko.test')
        ->set('form.name', 'Staff Ganti')
        ->call('save')
        ->assertHasNoErrors();

    expect($staff->fresh())->name->toBe('Staff Ganti')->password->toBe($hash);

    actingAs(adminLaneUser([
        'read user',
        'update user',
    ], 'manager@toko.test'));
    get(route('app.users.edit', ['record' => $owner->id]))->assertForbidden();
});

test('a user from another shop cannot be opened', function () {
    actingAs(adminLaneOwner());
    $stranger = User::create([
        'name' => 'Asing',
        'email' => 'asing@lain.test',
        'password' => bcrypt('x'),
    ]);

    get(route('app.users.edit', ['record' => $stranger->id]))->assertNotFound();
});

test('a user is deleted and restored', function () {
    actingAs(adminLaneOwner());
    $staff = adminLaneUser();

    Livewire::test(Index::class)
        ->call('deleteRecord', $staff->id)
        ->assertDispatched('app-toast', type: 'success');

    expect(User::find($staff->id))->toBeNull();

    Livewire::test(Index::class)
        ->set('filters.trashed', 'only')
        ->assertSee('staff@toko.test')
        ->call('restore', $staff->id);

    expect(User::find($staff->id))->not->toBeNull();
});
