<?php

namespace App\Policies\Tenants;

use App\Models\Company;
use App\Models\Tenants\User;
use App\Services\UserCompanyAssignment;

class CompanyPolicy
{
    /**
     * Determine whether the user can rename, disable or otherwise edit this
     * shop. What they may do in the current shop says nothing about it.
     */
    public function update(User $user, Company $company): bool
    {
        return app(UserCompanyAssignment::class)->mayAssign($user, $company);
    }

    /**
     * Determine whether the user can delete this shop.
     */
    public function delete(User $user, Company $company): bool
    {
        return app(UserCompanyAssignment::class)->mayAssign($user, $company);
    }
}
