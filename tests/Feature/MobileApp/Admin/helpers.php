<?php

use App\Models\Company;
use App\Models\Tenants\User;

/**
 * A non-owner member of the current company holding only the given permissions.
 */
function adminLaneUser(array $permissions = [], string $email = 'staff@toko.test'): User
{
    $user = User::create([
        'name' => 'Staff',
        'email' => $email,
        'password' => bcrypt('password'),
    ]);
    $user->companies()->syncWithoutDetaching([Company::currentId() => ['is_owner' => false]]);

    if ($permissions !== []) {
        $user->givePermissionTo($permissions);
    }

    return $user->fresh();
}

function adminLaneOwner(): User
{
    return User::firstOrFail();
}
