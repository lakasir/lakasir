<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * The permission existed for the API guard only. PermissionSeeder reaches
     * just the admin role of the company in context, so the admins of every
     * existing company get the web one here.
     */
    public function up(): void
    {
        $roles = DB::table('roles')->where('name', 'admin')->pluck('id');

        if ($roles->isEmpty()) {
            return;
        }

        $attributes = [
            'name' => 'enable secure initial price',
            'guard_name' => 'web',
        ];

        $permission = DB::table('permissions')->where($attributes)->value('id')
            ?? DB::table('permissions')->insertGetId([
                ...$attributes,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        foreach ($roles as $role) {
            DB::table('role_has_permissions')->insertOrIgnore([
                'permission_id' => $permission,
                'role_id' => $role,
            ]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')
            ->where('name', 'enable secure initial price')
            ->where('guard_name', 'web')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
