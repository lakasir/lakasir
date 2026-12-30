<?php

namespace App\Livewire\App\Users;

use App\Features\Role as RoleFeature;
use App\Features\User as UserFeature;
use App\Livewire\App\Concerns\SelectsRows;
use App\Livewire\App\ListScreen;
use App\Models\Company;
use App\Models\Tenants\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * @extends ListScreen<User>
 */
class Index extends ListScreen
{
    use SelectsRows;

    protected string|array|null $permission = 'read user';

    protected ?string $feature = UserFeature::class;

    protected function query(): Builder
    {
        return User::query()
            ->with([
                'companies',
                'roles',
                'profile',
            ])
            ->whereHas('companies', fn (Builder $query) => $query->whereKey(Company::currentId()))
            ->whereKeyNot(auth()->id())
            ->latest('created_at')
            ->latest('id');
    }

    protected function searchColumns(): array
    {
        return [
            'name',
            'email',
            'profile.phone',
        ];
    }

    protected function applyFilters(Builder $query, array $filters): Builder
    {
        return match ($filters['trashed'] ?? null) {
            'with' => $query->withTrashed(),
            'only' => $query->onlyTrashed(),
            default => $query,
        };
    }

    public function showsRoles(): bool
    {
        return (bool) feature(RoleFeature::class);
    }

    public function canEditRow(User $user): bool
    {
        return ! $user->trashed() && Gate::allows('update', $user);
    }

    public function canDeleteRow(User $user): bool
    {
        return ! $user->trashed() && Gate::allows('delete', $user);
    }

    public function canRestoreRow(User $user): bool
    {
        return $user->trashed() && Gate::allows('restore', $user);
    }

    public function restore(int $id): void
    {
        $user = $this->query()->onlyTrashed()->findOrFail($id);

        abort_unless(Gate::allows('restore', $user), 403);

        $user->restore();
        $this->forgetRows();
        $this->toast(__('Restored'));
    }

    public function render()
    {
        return view('livewire.app.users.index')->title(__('Users'));
    }
}
