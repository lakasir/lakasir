<?php

namespace App\Livewire\App\Users;

use App\Constants\Role as RoleName;
use App\Features\Role as RoleFeature;
use App\Features\User as UserFeature;
use App\Livewire\App\Concerns\ConfirmsDeletion;
use App\Livewire\App\FormScreen;
use App\Models\Company;
use App\Models\Tenants\Role;
use App\Models\Tenants\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * @extends FormScreen<User>
 */
class Form extends FormScreen
{
    use ConfirmsDeletion;

    protected ?string $feature = UserFeature::class;

    protected function model(): string
    {
        return User::class;
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique(User::class, 'email')->ignore($this->recordId)],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'password' => [$this->isEditing() ? 'nullable' : 'required', 'string', 'confirmed'],
            'password_confirmation' => ['nullable'],
            'role' => ['nullable', Rule::in(array_keys($this->roles()))],
        ];
    }

    protected function labels(): array
    {
        return [
            'name' => __('Name'),
            'email' => __('Email'),
            'phone' => __('Phone'),
            'address' => __('Address'),
            'password' => __('Password'),
            'password_confirmation' => __('Confirm New Password'),
            'role' => __('Role'),
        ];
    }

    protected function defaults(): array
    {
        return [
            'name' => null,
            'email' => null,
            'phone' => null,
            'address' => null,
            'password' => null,
            'password_confirmation' => null,
            'role' => Role::query()->where('name', RoleName::admin)->where('company_id', Company::currentId())->value('id'),
        ];
    }

    protected function fillFrom(Model $record): array
    {
        return [
            'name' => $record->name,
            'email' => $record->email,
            'phone' => $record->profile?->phone,
            'address' => $record->profile?->address,
            'password' => null,
            'password_confirmation' => null,
            'role' => $record->roles->first()?->getKey(),
        ];
    }

    public function showsRoles(): bool
    {
        return (bool) feature(RoleFeature::class);
    }

    /**
     * @return array<int, string>
     */
    public function roles(): array
    {
        return Role::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    protected function authorizeForm(): void
    {
        parent::authorizeForm();

        if ($this->isEditing()) {
            abort_unless($this->belongsToCurrentCompany($this->record), 404);
        }
    }

    protected function persist(array $data, ?Model $record): Model
    {
        $user = $record ?? new User;
        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
        ]);

        if (filled($data['password'] ?? null)) {
            $user->password = Hash::make($data['password']);
        }

        $user->save();

        $user->profile()->updateOrCreate([], [
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
        ]);

        if (! $record && ($companyId = Company::currentId())) {
            $user->companies()->syncWithoutDetaching([$companyId]);
        }

        if ($this->showsRoles()) {
            $user->syncRoles(array_map('intval', array_filter([$data['role'] ?? null])));
        }

        return $user;
    }

    protected function redirectTo(Model $record): string
    {
        return route('app.users.index');
    }

    protected function deletableQuery(): Builder
    {
        return User::query()->whereHas('companies', fn (Builder $query) => $query->whereKey(Company::currentId()));
    }

    protected function canDelete(Model $record): bool
    {
        return (int) $record->getKey() !== (int) auth()->id() && parent::canDelete($record);
    }

    protected function afterDelete(Model $record): void
    {
        $this->flashToast(__('Deleted'));
        $this->redirect(route('app.users.index'), navigate: true);
    }

    private function belongsToCurrentCompany(Model $user): bool
    {
        return $user->companies()->whereKey(Company::currentId())->exists();
    }

    public function render()
    {
        return view('livewire.app.users.form')
            ->title($this->isEditing() ? __('Edit user') : __('New user'));
    }
}
