<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const NAME = 'verify secure initial price';

    /**
     * Permission checks only read the web guard, the API's too, so the sanctum
     * permission never counted. Every role that holds it gets the web one.
     */
    public function up(): void
    {
        $sanctum = $this->permission('sanctum');

        if ($sanctum === null) {
            return;
        }

        $web = $this->permission('web') ?? DB::table('permissions')->insertGetId([
            'name' => self::NAME,
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (DB::table('role_has_permissions')->where('permission_id', $sanctum)->pluck('role_id') as $role) {
            DB::table('role_has_permissions')->insertOrIgnore([
                'permission_id' => $web,
                'role_id' => $role,
            ]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', self::NAME)->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function permission(string $guard): ?int
    {
        return DB::table('permissions')->where('name', self::NAME)->where('guard_name', $guard)->value('id');
    }
};
