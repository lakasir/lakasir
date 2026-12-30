<?php

namespace App\Livewire\App\Companies;

use App\Livewire\App\FormScreen;
use App\Models\Company;
use App\Models\Tenants\User;
use App\Services\ProvisionCompany;
use App\Services\UserCompanyAssignment;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;

/**
 * @extends FormScreen<Company>
 */
class Form extends FormScreen
{
    public string $userSearch = '';

    /** @var array<int, string> */
    protected array $warnings = [];

    protected function model(): string
    {
        return Company::class;
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'domain' => ['nullable', 'string', 'max:255'],
            'enabled' => ['boolean', function (string $attribute, mixed $value, Closure $fail): void {
                if (! $value && $this->record?->enabled && ! app(UserCompanyAssignment::class)->mayDisable($this->record)) {
                    $fail(__('This is the only active shop of its owner, so it cannot be disabled.'));
                }
            }],
            'users' => ['array'],
            'users.*' => ['integer'],
        ];
    }

    protected function labels(): array
    {
        return [
            'name' => __('Name'),
            'domain' => __('Domain'),
            'enabled' => __('Enabled'),
            'users' => __('Users'),
        ];
    }

    protected function defaults(): array
    {
        return [
            'name' => null,
            'domain' => null,
            'enabled' => true,
            'users' => [],
        ];
    }

    protected function fillFrom(Model $record): array
    {
        return [
            'name' => $record->name,
            'domain' => $record->domain,
            'enabled' => (bool) $record->enabled,
            'users' => $record->users()->pluck('users.id')->map(fn ($id) => (string) $id)->all(),
        ];
    }

    protected function authorizeForm(): void
    {
        abort_unless(CompanyAccess::allows(), 403);

        if ($this->isEditing()) {
            abort_unless(Company::query()->hasUser()->whereKey($this->recordId)->exists(), 404);
            Gate::authorize('update', $this->record);
        }
    }

    public function mayAssignUsers(): bool
    {
        $actor = auth()->user();

        return $this->isEditing()
            && $actor instanceof User
            && app(UserCompanyAssignment::class)->mayAssign($actor, $this->record);
    }

    #[Computed]
    public function userOptions(): Collection
    {
        $actor = auth()->user();

        if (! $actor instanceof User || ! $this->mayAssignUsers()) {
            return collect();
        }

        $term = trim($this->userSearch);

        return User::query()
            ->whereKey(app(UserCompanyAssignment::class)->visibleUserIds($actor))
            ->when($term !== '', fn ($query) => $query->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")))
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'email',
            ]);
    }

    protected function persist(array $data, ?Model $record): Model
    {
        if (! $record) {
            $company = app(ProvisionCompany::class)->create([
                'name' => $data['name'],
                'domain' => filled($data['domain'] ?? null) ? $data['domain'] : null,
                'owner' => auth()->user(),
                'provisioned_by' => 'local',
            ]);

            session()->put('company_id', $company->id);
            $company->makeCurrent();

            return $company;
        }

        $record->update([
            'name' => $data['name'],
            'domain' => filled($data['domain'] ?? null) ? $data['domain'] : null,
            'enabled' => (bool) ($data['enabled'] ?? false),
        ]);

        $actor = auth()->user();

        if ($actor instanceof User && $this->mayAssignUsers()) {
            $this->warnings = app(UserCompanyAssignment::class)->syncMembers($record, $data['users'] ?? [], $actor);
        }

        return $record;
    }

    protected function savedMessage(bool $created): string
    {
        if ($created) {
            return __('Shop created');
        }

        return $this->warnings === [] ? __('Saved') : implode(' ', array_map(fn (string $warning) => __($warning), $this->warnings));
    }

    protected function redirectTo(Model $record): string
    {
        return route('app.companies.index');
    }

    public function render()
    {
        return view('livewire.app.companies.form')
            ->title($this->isEditing() ? __('Edit shop') : __('New shop'));
    }
}
