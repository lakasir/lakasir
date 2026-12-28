<?php

namespace App\Services;

use App\Models\Tenants\Role;
use App\Models\Tenants\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;

/**
 * Who may give which role in the current shop. Nobody hands out, or takes
 * away, more than they hold themselves, and nobody changes their own role.
 * An owner holds every permission.
 */
class RoleAssignment
{
    /**
     * @return Collection<int, int>
     */
    public function heldPermissionIds(User $actor): Collection
    {
        return $actor->isOwner() ? Permission::query()->pluck('id') : $actor->getAllPermissions()->pluck('id');
    }

    /**
     * @return EloquentCollection<int, Role>
     */
    public function assignableRoles(User $actor): EloquentCollection
    {
        $held = $this->heldPermissionIds($actor);

        return Role::query()
            ->with('permissions:id')
            ->orderBy('name')
            ->get()
            ->filter(fn (Role $role): bool => $role->permissions->pluck('id')->diff($held)->isEmpty());
    }

    public function mayChangeRoleOf(User $actor, User $target): bool
    {
        return ! $actor->is($target)
            && $target->roles()->whereKeyNot($this->assignableRoles($actor)->modelKeys())->doesntExist();
    }

    /**
     * Why these roles cannot be given to $target (null for a new user), or
     * null. Roles that stay the same are never refused.
     *
     * @param  array<int, int>  $roleIds
     */
    public function refusal(User $actor, ?User $target, array $roleIds): ?string
    {
        $current = $target?->roles()->pluck('roles.id')->all() ?? [];

        if (array_diff($roleIds, $current) === [] && array_diff($current, $roleIds) === []) {
            return null;
        }

        if ($target !== null && $actor->is($target)) {
            return __('You cannot change your own role.');
        }

        $changed = Role::query()->whereKey([
            ...$roleIds,
            ...$current,
        ])->pluck('id');

        return $changed->diff($this->assignableRoles($actor)->modelKeys())->isEmpty()
            ? null
            : __('You can only assign a role whose permissions you all have.');
    }

    /**
     * @param  array<int, int>  $roleIds
     *
     * @throws ValidationException
     */
    public function assign(User $actor, User $target, array $roleIds): void
    {
        if ($reason = $this->refusal($actor, $target, $roleIds)) {
            throw ValidationException::withMessages(['roles' => $reason]);
        }

        $target->syncRoles($roleIds);
    }

    /**
     * Editing a role changes everyone who has it, so a member cannot edit the
     * role they have themselves. An owner does not get their access from a role.
     */
    public function mayEditRole(User $actor, Role $role): bool
    {
        return $actor->isOwner() || ! $actor->roles()->whereKey($role->getKey())->exists();
    }

    public function mayDeleteRole(User $actor, Role $role): bool
    {
        return $this->mayEditRole($actor, $role) && $this->assignableRoles($actor)->contains($role);
    }
}
