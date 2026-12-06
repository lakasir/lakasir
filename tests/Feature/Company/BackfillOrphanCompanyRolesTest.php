<?php

use App\Models\Company;
use App\Models\Tenants\Role;
use App\Models\Tenants\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\RefreshDatabaseWithTenant;

uses(RefreshDatabaseWithTenant::class);

function backfillOrphanCompanyRoles(): void
{
    $migration = require database_path('migrations/2026_12_04_000000_backfill_orphan_company_roles.php');

    $migration->up();
}

function orphanRole(string $name, int $userId, int $companyId): int
{
    $roleId = DB::table('roles')->insertGetId([
        'name' => $name,
        'guard_name' => 'web',
        'company_id' => null,
    ]);

    DB::table('model_has_roles')->insert([
        'role_id' => $roleId,
        'company_id' => $companyId,
        'model_id' => $userId,
        'model_type' => User::class,
    ]);

    return $roleId;
}

test('an orphan role takes the company of the only company it was assigned in', function () {
    $company = Company::firstOrFail();
    $user = User::firstOrFail();

    $roleId = orphanRole('supervisor', $user->id, $company->id);

    backfillOrphanCompanyRoles();

    expect(DB::table('roles')->where('id', $roleId)->value('company_id'))->toBe($company->id);
});

test('an orphan role that collides with a role in that company is merged into it', function () {
    $company = Company::firstOrFail();
    $user = User::firstOrFail();

    $current = Role::create(['name' => 'kasir', 'guard_name' => 'web']);
    $current->permissions()->sync([Permission::where('name', 'read product')->where('guard_name', 'web')->value('id')]);

    $roleId = orphanRole('kasir', $user->id, $company->id);
    $orphanOnly = Permission::where('name', 'read selling')->where('guard_name', 'web')->value('id');
    DB::table('role_has_permissions')->insert(['role_id' => $roleId, 'permission_id' => $orphanOnly]);

    backfillOrphanCompanyRoles();

    $permissions = DB::table('role_has_permissions')
        ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
        ->where('role_id', $current->id)
        ->pluck('permissions.name')
        ->all();

    expect(DB::table('roles')->where('id', $roleId)->exists())->toBeFalse()
        ->and($permissions)->toContain('read product', 'read selling')
        ->and(DB::table('model_has_roles')->where('role_id', $current->id)->where('model_id', $user->id)->exists())->toBeTrue();
});
