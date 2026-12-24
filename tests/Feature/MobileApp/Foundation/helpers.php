<?php

use App\Models\Company;
use App\Models\Tenants\User;
use Illuminate\Support\Facades\Route;

/**
 * A user of the current company who is not its owner, with only the given
 * permissions (owners pass every permission check).
 */
function mobileAppUser(string $email = 'kasir@toko.test', array $permissions = []): User
{
    $user = User::create([
        'name' => $email,
        'email' => $email,
        'password' => bcrypt('password'),
    ]);

    $user->companies()->syncWithoutDetaching([Company::currentId() => ['is_owner' => false]]);

    if ($permissions !== []) {
        $user->givePermissionTo($permissions);
    }

    return $user->fresh();
}

/**
 * Stand-in routes for modules other lanes own, so the menu has something to show.
 */
function fakeMobileAppRoutes(array $names): void
{
    foreach ($names as $name) {
        Route::get('/app/__fake/'.$name, fn () => 'ok')->name($name);
    }

    app('router')->getRoutes()->refreshNameLookups();
}
