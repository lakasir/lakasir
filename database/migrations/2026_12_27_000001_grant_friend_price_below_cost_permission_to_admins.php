<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * PermissionSeeder only reaches the admin role of the company in context,
     * so the admins of every existing company get the new permission here, for
     * both guards. Nothing else of a role changes; a custom role gets it from
     * the shop owner.
     */
    public function up(): void
    {
        $roles = DB::table('roles')->where('name', 'admin')->pluck('id');

        if ($roles->isEmpty()) {
            return;
        }

        foreach (['web', 'sanctum'] as $guard) {
            $permission = DB::table('permissions')
                ->where('name', 'use friend price below cost')
                ->where('guard_name', $guard)
                ->value('id');

            $permission ??= DB::table('permissions')->insertGetId([
                'name' => 'use friend price below cost',
                'guard_name' => $guard,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($roles as $role) {
                DB::table('role_has_permissions')->insertOrIgnore([
                    'permission_id' => $permission,
                    'role_id' => $role,
                ]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', 'use friend price below cost')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
