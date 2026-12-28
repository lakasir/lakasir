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
     * An account (name, email, password, profile) is one login for every shop
     * it belongs to, so changing it takes control over all of them. The owner
     * of a shop is only changed by themselves.
     */
    public function mayChangeAccount(User $actor, User $target): bool
    {
        return $actor->is($target)
            || (! $target->ownsAnyCompany() && $this->controlsEveryShopOf($actor, $target, 'update user'));
    }

    /**
     * Deleting or restoring an account does so in every shop it belongs to. To
     * take a shared account out of one shop, remove the membership instead.
     */
    public function mayDeleteAccount(User $actor, User $target): bool
    {
        return $this->controlsEveryShopOf($actor, $target, 'delete user');
    }

    /**
     * Disabling a shop is refused when one of its owners would have no active
     * shop of their own left, whoever asks for it.
     */
    public function mayDisable(Company $company): bool
    {
        return $company->users()
            ->wherePivot('is_owner', true)
            ->whereDoesntHave('companies', fn ($query) => $query
                ->where('user_companies.is_owner', true)
                ->where('companies.enabled', true)
                ->whereKeyNot($company->getKey()))
            ->doesntExist();
    }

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
        return $this->holds($actor, $company, self::PERMISSION);
    }

    /**
     * The users a company form may offer: everyone who already belongs to a
     * company the actor may assign. The company being edited is always one of
     * those, so every current member is visible and a member missing from the
     * submitted state really is a removal.
     *
     * @return array<int, int>
     */
    public function visibleUserIds(User $actor): array
    {
        $allowed = $this->assignableIds($actor);

        if ($allowed === []) {
            return [];
        }

        return User::query()
            ->whereHas('companies', fn ($query) => $query->whereIn('companies.id', $allowed))
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Which users belong to this shop. Attach and detach are both limited to
     * the users the actor can see, so a tampered state cannot reach past them.
     *
     * @param  mixed  $state
     * @return array<int, string> warnings to show the actor
     */
    public function syncMembers(Company $company, $state, User $actor): array
    {
        if (! $this->mayAssign($actor, $company)) {
            return ['You cannot assign users to this company'];
        }

        $visible = $this->visibleUserIds($actor);

        $requested = collect(Arr::wrap($state))
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $members = $company->users()->get()->keyBy(fn (User $user): int => (int) $user->getKey());
        $current = $members->keys()->map(fn ($id): int => (int) $id)->all();

        $attach = array_values(array_intersect(array_diff($requested, $current), $visible));
        $detach = array_values(array_intersect(array_diff($current, $requested), $visible));

        $warnings = [];

        if (Company::currentId() === (int) $company->getKey()
            && in_array((int) $actor->getKey(), $detach, true)) {
            $detach = array_values(array_diff($detach, [(int) $actor->getKey()]));
            $warnings[] = 'You cannot remove yourself from the current company';
        }

        $owned = $company->users()
            ->wherePivot('is_owner', true)
            ->pluck('users.id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $kept = array_values(array_intersect($detach, $owned));

        if ($kept !== []) {
            $detach = array_values(array_diff($detach, $kept));
            $warnings[] = 'Owned memberships cannot be removed here; ownership is per membership and is not editable in this form';
        }

        if ($attach !== []) {
            $company->users()->syncWithoutDetaching($attach);
        }

        if ($detach !== []) {
            $company->users()->detach($detach);
        }

        $company->unsetRelation('users');

        return $warnings;
    }

    private function controlsEveryShopOf(User $actor, User $target, string $permission): bool
    {
        $shops = $target->companies()->get();

        return $shops->isNotEmpty() && $shops->every(
            fn (Company $shop): bool => $target->isOwner($shop->getKey())
                ? $actor->isOwner($shop->getKey())
                : $this->holds($actor, $shop, $permission),
        );
    }

    /**
     * A removed member keeps their role rows, so the membership is checked
     * before the permission.
     */
    private function holds(User $actor, Company $company, string $permission): bool
    {
        if ($actor->isOwner($company->getKey())) {
            return true;
        }

        if (! $actor->companies()->whereKey($company->getKey())->exists()) {
            return false;
        }

        return $this->withinCompany($company, function () use ($actor, $permission): bool {
            $member = User::find($actor->getKey());

            return $member !== null
                && $member->getAllPermissions()->contains('name', $permission);
        });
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
