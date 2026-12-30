<?php

namespace App\Policies\Tenants;

use App\Models\Company;
use App\Models\Tenants\User;
use App\Models\Tenants\User as ModelsUser;
use App\Services\UserCompanyAssignment;

class UserPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('read user');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, ModelsUser $member): bool
    {
        return $user->can('read user');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->can('create user');
    }

    /**
     * Determine whether the user can open the member of this shop and assign
     * their role. The account itself (email, password) is guarded by
     * UserCompanyAssignment::mayChangeAccount().
     */
    public function update(User $user, ModelsUser $member): bool
    {
        if ($member->isOwner() || ! $this->inCurrentShop($member)) {
            return false;
        }

        return $user->can('update user');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, ModelsUser $member): bool
    {
        return $this->inCurrentShop($member)
            && $user->can('delete user')
            && app(UserCompanyAssignment::class)->mayDeleteAccount($user, $member);
    }

    /**
     * Determine whether the user can delete in bulk; each record is still
     * checked with delete().
     */
    public function deleteAny(User $user): bool
    {
        return $user->can('delete user');
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, ModelsUser $member): bool
    {
        return $this->delete($user, $member);
    }

    private function inCurrentShop(ModelsUser $member): bool
    {
        return $member->companies()->whereKey(Company::currentId())->exists();
    }
}
