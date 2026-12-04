<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Tenants\User;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Spatie\Permission\PermissionRegistrar;

/**
 * Who may change a user's company memberships. Ownership is per membership, so
 * the owner of one shop can only act there; a delegated member needs the
 * `assign user` permission inside the company they are acting for.
 */
class UserCompanyAssignment
{
    public const PERMISSION = 'assign user';

    /**
     * @return array<int, int>
     */
    public function assignableIds(User $actor): array
    {
        return $this->memberships($actor)
            ->filter(fn (Company $company): bool => $this->mayAssign($actor, $company))
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    public function mayAssign(User $actor, Company $company): bool
    {
        if ($actor->isOwner($company->getKey())) {
            return true;
        }

        return $this->withinCompany($company, function () use ($actor): bool {
            $member = User::find($actor->getKey());

            return $member !== null
                && $member->getAllPermissions()->contains('name', self::PERMISSION);
        });
    }

    /**
     * @param  mixed  $state
     * @return array<int, string> warnings to show the actor
     */
    public function sync(User $member, $state, User $actor): array
    {
        $allowed = $this->assignableIds($actor);

        $requested = collect(Arr::wrap($state))
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $memberships = $member->companies()->get()->keyBy(fn (Company $company): int => (int) $company->getKey());
        $current = $memberships->keys()->map(fn ($id): int => (int) $id)->all();

        $attach = array_values(array_intersect(array_diff($requested, $current), $allowed));
        $detach = array_values(array_intersect(array_diff($current, $requested), $allowed));

        $warnings = [];

        $currentCompanyId = Company::currentId();

        if ($currentCompanyId !== null
            && (int) $actor->getKey() === (int) $member->getKey()
            && in_array((int) $currentCompanyId, $detach, true)) {
            $detach = array_values(array_diff($detach, [(int) $currentCompanyId]));
            $warnings[] = 'You cannot remove yourself from the current company';
        }

        $owned = $memberships
            ->filter(fn (Company $company): bool => (bool) $company->pivot->is_owner)
            ->keys()->map(fn ($id): int => (int) $id)->all();

        $kept = array_values(array_intersect($detach, $owned));

        if ($kept !== []) {
            $detach = array_values(array_diff($detach, $kept));
            $warnings[] = 'Owned companies cannot be removed here; ownership is per membership and is not editable in this form';
        }

        if ($attach !== []) {
            $member->companies()->syncWithoutDetaching($attach);
        }

        if ($detach !== []) {
            $member->companies()->detach($detach);
        }

        $member->unsetRelation('companies');

        return $warnings;
    }

    /**
     * @return Collection<int, Company>
     */
    private function memberships(User $actor)
    {
        return Company::query()
            ->whereHas('users', fn ($query) => $query->whereKey($actor->getKey()))
            ->orderBy('name')
            ->get();
    }

    private function withinCompany(Company $company, Closure $callback): mixed
    {
        $registrar = app(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();

        $registrar->setPermissionsTeamId($company->getKey());
        $registrar->forgetCachedPermissions();

        try {
            return $callback();
        } finally {
            $registrar->setPermissionsTeamId($previous);
            $registrar->forgetCachedPermissions();
        }
    }
}
