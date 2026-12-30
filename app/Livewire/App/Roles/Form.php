<?php

namespace App\Livewire\App\Roles;

use App\Features\Role as RoleFeature;
use App\Livewire\App\Concerns\ConfirmsDeletion;
use App\Livewire\App\FormScreen;
use App\Models\Company;
use App\Models\Tenants\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * @extends FormScreen<Role>
 *
 * @property-read Collection<int, string> $webOptions
 * @property-read Collection<int, string> $mobileOptions
 */
class Form extends FormScreen
{
    use ConfirmsDeletion;

    protected ?string $feature = RoleFeature::class;

    public string $permissionSearch = '';

    protected function model(): string
    {
        return Role::class;
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique(Role::class, 'name')
                ->where('company_id', Company::currentId())
                ->where('guard_name', 'web')
                ->ignore($this->recordId)],
            'web_permissions' => ['array'],
            'web_permissions.*' => ['integer', Rule::in($this->permissionsFor('web')->keys()->all())],
            'mobile_permissions' => ['array'],
            'mobile_permissions.*' => ['integer', Rule::in($this->permissionsFor('sanctum')->keys()->all())],
        ];
    }

    protected function labels(): array
    {
        return [
            'name' => __('Name'),
            'web_permissions' => __('Web app permissions'),
            'mobile_permissions' => __('Mobile app permissions'),
        ];
    }

    protected function defaults(): array
    {
        return [
            'name' => null,
            'web_permissions' => [],
            'mobile_permissions' => [],
        ];
    }

    protected function fillFrom(Model $record): array
    {
        return [
            'name' => $record->name,
            'web_permissions' => $record->webPermissions()->pluck('permissions.id')->map(fn ($id) => (string) $id)->all(),
            'mobile_permissions' => $record->mobilePermissions()->pluck('permissions.id')->map(fn ($id) => (string) $id)->all(),
        ];
    }

    /**
     * Only what the user holds can be given or taken away. Other permissions of the role are not in the
     * list and stay as they are.
     *
     * @return Collection<int, string>
     */
    public function permissionsFor(string $guard): Collection
    {
        return Permission::query()->where('guard_name', $guard)->orderBy('name')->pluck('name', 'id');
    }

    /**
     * @return Collection<int, string>
     */
    #[Computed]
    public function webOptions(): Collection
    {
        return $this->filterOptions($this->permissionsFor('web'));
    }

    /**
     * @return Collection<int, string>
     */
    #[Computed]
    public function mobileOptions(): Collection
    {
        return $this->filterOptions($this->permissionsFor('sanctum'));
    }

    public function toggleAll(string $field): void
    {
        abort_unless(in_array($field, [
            'web_permissions',
            'mobile_permissions',
        ], true), 404);

        $options = ($field === 'web_permissions' ? $this->webOptions : $this->mobileOptions)->keys()->map(fn ($id) => (string) $id);
        $current = collect($this->form[$field] ?? [])->map(fn ($id) => (string) $id);

        $this->form[$field] = $options->diff($current)->isEmpty()
            ? $current->diff($options)->values()->all()
            : $current->merge($options)->unique()->values()->all();
    }

    protected function persist(array $data, ?Model $record): Model
    {
        $role = $record ?? new Role(['guard_name' => 'web']);
        $role->name = $data['name'];
        $role->save();

        $role->permissions()->sync(array_map('intval', array_merge($data['web_permissions'] ?? [], $data['mobile_permissions'] ?? [])));

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $role;
    }

    protected function redirectTo(Model $record): string
    {
        return route('app.roles.index');
    }

    protected function deletableQuery(): Builder
    {
        return Role::query();
    }

    protected function afterDelete(Model $record): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->flashToast(__('Deleted'));
        $this->redirect(route('app.roles.index'), navigate: true);
    }

    private function filterOptions(Collection $options): Collection
    {
        $term = mb_strtolower(trim($this->permissionSearch));

        return $term === '' ? $options : $options->filter(fn (string $name) => str_contains(mb_strtolower($name), $term));
    }

    public function render()
    {
        return view('livewire.app.roles.form')
            ->title($this->isEditing() ? __('Edit role') : __('New role'));
    }
}
