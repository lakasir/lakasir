<?php

namespace App\Livewire\App\Support;

use App\Models\Tenants\User;

/**
 * One answer to "may this user open this screen": every permission given
 * (spatie names, the same the Filament resource checks) and the Pennant
 * feature flag when there is one. Owners pass every permission (Gate::after).
 */
class Access
{
    /**
     * @param  string|array<int, string>|null  $permissions  all are required
     * @param  class-string|string|null  $feature  Pennant feature class or name
     */
    public static function allows(string|array|null $permissions = null, ?string $feature = null, ?User $user = null): bool
    {
        $user ??= auth()->user();

        if (! $user) {
            return false;
        }

        if ($feature !== null && ! feature($feature)) {
            return false;
        }

        foreach ((array) $permissions as $permission) {
            if (! $user->can($permission)) {
                return false;
            }
        }

        return true;
    }
}
