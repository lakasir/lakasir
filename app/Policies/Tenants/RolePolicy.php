<?php

namespace App\Policies\Tenants;

use App\Models\Tenants\Role;
use App\Models\Tenants\User;
use App\Services\RoleAssignment;

class RolePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('read role');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Role $role): bool
    {
        return $user->can('read role');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->can('create role');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Role $role): bool
    {
        return $user->can('update role') && app(RoleAssignment::class)->mayEditRole($user, $role);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Role $role): bool
    {
        return $user->can('delete role') && app(RoleAssignment::class)->mayDeleteRole($user, $role);
    }

    /**
     * Determine whether the user can delete in bulk; each role is still
     * checked with delete().
     */
    public function deleteAny(User $user): bool
    {
        return $user->can('delete role');
    }
}
