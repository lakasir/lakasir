<?php

namespace App\Livewire\App\Concerns;

use App\Livewire\App\Support\Access;

/**
 * Screen-level gate, checked on the first render and on every update: the
 * `$permission` (string or list, all required) and the `$feature` Pennant
 * flag declared on the component. Failing either is a 403.
 */
trait AuthorizesScreen
{
    public function bootAuthorizesScreen(): void
    {
        $this->authorizeScreen();
    }

    protected function authorizeScreen(): void
    {
        $permission = property_exists($this, 'permission') ? $this->permission : null;
        $feature = property_exists($this, 'feature') ? $this->feature : null;

        abort_unless(Access::allows($permission, $feature), 403);
    }

    /**
     * For buttons and sections inside a screen: `@if ($this->allows('create product'))`.
     */
    public function allows(string|array $permission, ?string $feature = null): bool
    {
        return Access::allows($permission, $feature);
    }

    protected function authorizeTo(string|array|null $permission, ?string $feature = null): void
    {
        abort_unless(Access::allows($permission, $feature), 403);
    }
}
