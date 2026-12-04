<?php

namespace App\Models\Tenants;

use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Permission\Models\Role as ModelsRole;
use Spatie\Permission\PermissionRegistrar;

/**
 * @mixin IdeHelperRole
 */
class Role extends ModelsRole
{
    use BelongsToCompany;

    /**
     * Spatie's own relation ignores the team key, so a user holding the same
     * role in two companies would be counted in both.
     */
    public function users(): BelongsToMany
    {
        return parent::users()->wherePivot(
            config('permission.column_names.team_foreign_key'),
            app(PermissionRegistrar::class)->getPermissionsTeamId(),
        );
    }

    protected function usersCount(): Attribute
    {
        return Attribute::make(
            get: fn (): int => $this->users()->distinct()->count('users.id'),
        );
    }

    public function mobilePermissions(): BelongsToMany
    {
        return $this->belongsToMany(
            config('permission.models.permission'),
            config('permission.table_names.role_has_permissions'),
            app(PermissionRegistrar::class)->pivotRole,
            app(PermissionRegistrar::class)->pivotPermission
        )->where('guard_name', 'sanctum');
    }

    public function webPermissions(): BelongsToMany
    {
        return $this->belongsToMany(
            config('permission.models.permission'),
            config('permission.table_names.role_has_permissions'),
            app(PermissionRegistrar::class)->pivotRole,
            app(PermissionRegistrar::class)->pivotPermission
        )->where('guard_name', 'web');
    }
}
