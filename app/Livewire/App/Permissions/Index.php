<?php

namespace App\Livewire\App\Permissions;

use App\Features\Permission as PermissionFeature;
use App\Livewire\App\ListScreen;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Models\Permission;

/**
 * @extends ListScreen<Permission>
 */
class Index extends ListScreen
{
    protected string|array|null $permission = 'read permission';

    protected ?string $feature = PermissionFeature::class;

    protected bool $deletes = false;

    protected int $perPage = 50;

    protected function query(): Builder
    {
        return Permission::query()->orderBy('name');
    }

    protected function searchColumns(): array
    {
        return ['name'];
    }

    protected function applyFilters(Builder $query, array $filters): Builder
    {
        return match ($filters['guard'] ?? null) {
            'web' => $query->where('guard_name', 'web'),
            'sanctum' => $query->where('guard_name', 'sanctum'),
            default => $query,
        };
    }

    public function render()
    {
        return view('livewire.app.permissions.index')->title(__('Permissions'));
    }
}
