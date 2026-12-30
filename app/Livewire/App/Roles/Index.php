<?php

namespace App\Livewire\App\Roles;

use App\Features\Role as RoleFeature;
use App\Livewire\App\Concerns\SelectsRows;
use App\Livewire\App\ListScreen;
use App\Models\Tenants\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\PermissionRegistrar;

/**
 * @extends ListScreen<Role>
 */
class Index extends ListScreen
{
    use SelectsRows;

    protected string|array|null $permission = 'read role';

    protected ?string $feature = RoleFeature::class;

    protected function query(): Builder
    {
        return Role::query()->withCount(['users as users_count'])->orderBy('name');
    }

    protected function searchColumns(): array
    {
        return ['name'];
    }

    protected function afterDelete(Model $record): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->forgetRows();
    }

    protected function afterDeleteSelected(int $deleted): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function render()
    {
        return view('livewire.app.roles.index')->title(__('Roles'));
    }
}
