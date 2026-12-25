<?php

use App\Features\Permission as PermissionFeature;
use App\Features\Role as RoleFeature;
use App\Livewire\App\Permissions\Index as PermissionIndex;
use App\Livewire\App\Roles\Form;
use App\Livewire\App\Roles\Index;
use App\Models\Tenants\Role;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Feature::activate(RoleFeature::class);
    Feature::activate(PermissionFeature::class);
});

test('the role list renders with its user count', function () {
    actingAs(adminLaneOwner());
    Role::create([
        'name' => 'gudang',
        'guard_name' => 'web',
    ]);

    get(route('app.roles.index'))->assertOk()->assertSee('gudang');

    Livewire::test(Index::class)->set('search', 'zzz')->assertDontSee('gudang');
});

test('roles are forbidden without read role', function () {
    actingAs(adminLaneUser());

    get(route('app.roles.index'))->assertForbidden();
});

test('roles are forbidden while the feature is off', function () {
    actingAs(adminLaneOwner());
    Feature::deactivate(RoleFeature::class);

    get(route('app.roles.index'))->assertForbidden();
});

test('a role is created with web and mobile permissions', function () {
    actingAs(adminLaneOwner());
    $web = Permission::where('guard_name', 'web')->where('name', 'read product')->firstOrFail();
    $mobile = Permission::firstOrCreate([
        'name' => 'adminlane mobile',
        'guard_name' => 'sanctum',
    ]);

    Livewire::test(Form::class)
        ->call('save')
        ->assertHasErrors('form.name')
        ->set('form.name', 'Pramuniaga')
        ->set('form.web_permissions', [(string) $web->id])
        ->set('form.mobile_permissions', [(string) $mobile->id])
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('app.roles.index'));

    $role = Role::where('name', 'Pramuniaga')->firstOrFail();
    expect($role->webPermissions()->pluck('permissions.id')->all())->toBe([$web->id])
        ->and($role->mobilePermissions()->pluck('permissions.id')->all())->toBe([$mobile->id]);

    Livewire::test(Form::class, ['record' => $role->id])
        ->assertSet('form.web_permissions', [(string) $web->id])
        ->set('form.web_permissions', [])
        ->call('save')
        ->assertHasNoErrors();

    expect($role->webPermissions()->count())->toBe(0)
        ->and($role->mobilePermissions()->count())->toBe(1);
});

test('toggle all selects every visible permission of a guard', function () {
    actingAs(adminLaneOwner());

    $component = Livewire::test(Form::class)
        ->set('permissionSearch', 'product')
        ->call('toggleAll', 'web_permissions');

    $expected = Permission::where('guard_name', 'web')->where('name', 'like', '%product%')->count();
    expect(count($component->get('form.web_permissions')))->toBe($expected);

    $component->call('toggleAll', 'web_permissions');
    expect($component->get('form.web_permissions'))->toBe([]);
});

test('a role is deleted', function () {
    actingAs(adminLaneOwner());
    $role = Role::create([
        'name' => 'sementara',
        'guard_name' => 'web',
    ]);

    Livewire::test(Index::class)
        ->call('deleteRecord', $role->id)
        ->assertDispatched('app-toast', type: 'success');

    expect(Role::find($role->id))->toBeNull();
});

test('the permission list filters by guard and is gated', function () {
    actingAs(adminLaneOwner());
    Permission::firstOrCreate([
        'name' => 'adminlane mobile',
        'guard_name' => 'sanctum',
    ]);

    get(route('app.permissions.index'))->assertOk();

    Livewire::test(PermissionIndex::class)
        ->set('search', 'adminlane')
        ->assertSee('adminlane mobile')
        ->set('filters.guard', 'web')
        ->assertDontSee('adminlane mobile');
});

test('the permission list needs read permission', function () {
    actingAs(adminLaneUser());

    get(route('app.permissions.index'))->assertForbidden();
});
