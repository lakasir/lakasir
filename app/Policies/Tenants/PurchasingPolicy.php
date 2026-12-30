<?php

namespace App\Policies\Tenants;

use App\Constants\PurchasingStatus;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\User;

class PurchasingPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('read purchasing');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Purchasing $purchasing): bool
    {
        return $user->can('read purchasing');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->can('create purchasing');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Purchasing $purchasing): bool
    {
        return $user->can('update purchasing');
    }

    /**
     * Determine whether the user can edit the document itself. An approved one
     * is final; update() stays open for it, because it can still be marked paid.
     */
    public function updateDetails(User $user, Purchasing $purchasing): bool
    {
        return $purchasing->status !== PurchasingStatus::approved && $this->update($user, $purchasing);
    }

    /**
     * Determine whether the user can move the model to this status. Approving
     * is its own permission, and an approved model is final.
     */
    public function changeStatus(User $user, Purchasing $purchasing, string $status): bool
    {
        return $purchasing->status !== PurchasingStatus::approved
            && $user->can($status === PurchasingStatus::approved ? 'approve purchasing' : 'update purchasing');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Purchasing $purchasing): bool
    {
        return $user->can('delete purchasing');
    }
}
