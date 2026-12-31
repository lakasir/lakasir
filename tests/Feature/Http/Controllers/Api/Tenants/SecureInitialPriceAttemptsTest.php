<?php

use App\Models\Company;
use App\Models\Tenants\SecureInitialPrice;
use App\Models\Tenants\Setting;
use App\Models\Tenants\User;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\RefreshDatabaseWithTenant;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Setting::set('secure_initial_price_enabled', true);
    $this->user = User::firstOrFail();
    $this->user->update(['password' => bcrypt('password')]);
    Sanctum::actingAs($this->user);
    $this->verify = fn (string $password) => $this->postJson('/api/setting/secure-initial-price/verify', [
        'password' => $password,
    ]);
    $this->change = fn (string $oldPassword) => $this->postJson('/api/setting/secure-initial-price', [
        'old_password' => $oldPassword,
        'password' => 'new-secret',
        'password_confirmation' => 'new-secret',
    ]);
});

test('the API refuses the right password after five wrong ones, for fifteen minutes', function () {
    foreach (range(1, 5) as $attempt) {
        ($this->verify)('wrong')->assertForbidden();
    }

    expect(($this->verify)('password')->assertForbidden()->json('message'))->toContain('15');

    $this->travel(16)->minutes();
    ($this->verify)('password')->assertOk();
});

test('changing the secure password shares the limit', function () {
    SecureInitialPrice::create([
        'user_id' => $this->user->id,
        'password' => bcrypt('secret'),
    ]);

    foreach (range(1, 3) as $attempt) {
        ($this->verify)('wrong')->assertForbidden();
    }
    foreach (range(1, 2) as $attempt) {
        ($this->change)('wrong')->assertForbidden();
    }

    ($this->change)('secret')->assertForbidden();
    ($this->verify)('secret')->assertForbidden();

    $this->travel(16)->minutes();
    ($this->change)('secret')->assertOk();
    ($this->verify)('new-secret')->assertOk();
});

test('a right password starts the count again', function () {
    foreach (range(1, 2) as $round) {
        foreach (range(1, 4) as $attempt) {
            ($this->verify)('wrong')->assertForbidden();
        }
        ($this->verify)('password')->assertOk();
    }
});

function secureApiStaff(string $email, string $permission): User
{
    $user = User::create([
        'name' => 'Staff',
        'email' => $email,
        'password' => bcrypt('password'),
    ]);
    $user->companies()->syncWithoutDetaching([Company::currentId() => ['is_owner' => false]]);
    $user->givePermissionTo($permission);

    return $user->fresh();
}

test('only the owner sets the password and a cashier needs it', function () {
    $cashier = secureApiStaff('kasir@toko.test', 'verify secure initial price');
    $manager = secureApiStaff('manager@toko.test', 'enable secure initial price');
    $set = fn () => $this->postJson('/api/setting/secure-initial-price', [
        'password' => 'secret',
        'password_confirmation' => 'secret',
    ]);

    Sanctum::actingAs($cashier);
    ($this->verify)('password')->assertForbidden()->assertJsonPath('message', 'secure initial price password is not valid');

    Sanctum::actingAs($manager);
    $set()->assertForbidden()->assertJsonPath('message', 'only the shop owner can set the secure initial price password');
    expect(SecureInitialPrice::query()->exists())->toBeFalse();

    Sanctum::actingAs($this->user);
    $set()->assertOk();

    Sanctum::actingAs($cashier);
    ($this->verify)('password')->assertForbidden()->assertJsonPath('message', 'secure initial price password is not valid');
    ($this->verify)('secret')->assertOk();
});

test('the migration lets every role with the sanctum permission verify', function () {
    $name = 'verify secure initial price';
    $migration = require database_path('migrations/2026_12_30_000001_copy_verify_secure_initial_price_permission_to_web.php');
    $migration->down();

    $cashierRole = Role::create(['name' => 'kasir', 'guard_name' => 'web']);
    $cashierRole->permissions()->attach(Permission::where('name', $name)->where('guard_name', 'sanctum')->sole());
    $otherRole = Role::create(['name' => 'gudang', 'guard_name' => 'web']);
    $cashier = secureApiStaff('kasir@toko.test', 'read selling');
    $cashier->assignRole($cashierRole);
    SecureInitialPrice::create([
        'user_id' => $this->user->id,
        'password' => bcrypt('secret'),
    ]);

    Sanctum::actingAs($cashier->fresh());
    ($this->verify)('secret')->assertForbidden();

    $migration->up();
    $migration->up();

    Sanctum::actingAs($cashier->fresh());
    ($this->verify)('secret')->assertOk();
    expect($otherRole->permissions()->count())->toBe(0);
});
