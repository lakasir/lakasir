<?php

namespace App\Livewire\App\Companies;

use App\Models\Tenants\User;
use App\Services\UserCompanyAssignment;

/**
 * Same gate as CompanyResource::canAccess(): the owner of the current shop,
 * or a member holding the "assign user" permission.
 */
class CompanyAccess
{
    public static function allows(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->isOwner() || $user->can(UserCompanyAssignment::PERMISSION));
    }
}
