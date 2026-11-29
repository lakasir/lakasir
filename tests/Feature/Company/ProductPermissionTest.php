<?php

use App\Models\Company;
use App\Models\Tenants\Category;
use App\Models\Tenants\Product;
use App\Models\Tenants\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\RefreshDatabaseWithTenant;

uses(RefreshDatabaseWithTenant::class);

function cashierWithProductPermissions(): User
{
    $role = Role::firstOrCreate([
        'name' => 'kasir',
        'company_id' => Company::currentId(),
        'guard_name' => 'web',
    ]);

    foreach (['read product', 'create product'] as $name) {
        $role->permissions()->syncWithoutDetaching(
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']),
        );
    }

    $user = User::create([
        'name' => 'Kasir',
        'email' => 'kasir@toko.test',
        'password' => bcrypt('password'),
    ]);

    $user->companies()->syncWithoutDetaching([Company::currentId() => ['is_owner' => false]]);
    $user->assignRole($role);

    return $user->fresh();
}

test('a cashier gets only the abilities their role grants', function () {
    $product = Product::factory()->create(['category_id' => Category::factory()->create()->id]);

    $user = cashierWithProductPermissions();

    expect($user->isOwner())->toBeFalse()
        ->and($user->can('view', $product))->toBeTrue()
        ->and($user->can('update', $product))->toBeFalse()
        ->and($user->can('delete', $product))->toBeFalse()
        ->and($user->can('forceDelete', $product))->toBeFalse();
});

test('an owner can update, delete and force delete a product', function () {
    $product = Product::factory()->create(['category_id' => Category::factory()->create()->id]);

    $owner = User::firstOrFail();

    expect($owner->isOwner())->toBeTrue()
        ->and($owner->can('update', $product))->toBeTrue()
        ->and($owner->can('delete', $product))->toBeTrue()
        ->and($owner->can('forceDelete', $product))->toBeTrue();
});
