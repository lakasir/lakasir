<?php

namespace App\Livewire\App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;

/**
 * Create and edit in one screen. The route passes `{record}` for edit and
 * nothing for create. Fields live in `$form`; rules() and labels() are keyed
 * by field name without the "form." prefix.
 *
 * Permission: `$createPermission` / `$updatePermission` when set, else the
 * model policy's create() / update().
 *
 * @template TModel of Model
 *
 * @property-read ?TModel $record
 */
abstract class FormScreen extends Screen
{
    public ?int $recordId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    protected ?string $createPermission = null;

    protected ?string $updatePermission = null;

    /**
     * @return class-string<TModel>
     */
    abstract protected function model(): string;

    /**
     * @return array<string, mixed>
     */
    abstract protected function rules(): array;

    /**
     * @param  TModel  $record
     */
    abstract protected function redirectTo(Model $record): string;

    public function mount(int|string|null $record = null): void
    {
        $this->recordId = $record !== null ? (int) $record : null;
        $this->authorizeForm();
        $this->form = $this->recordId ? $this->fillFrom($this->record) : $this->defaults();
    }

    public function save(): void
    {
        $this->authorizeForm();

        $data = $this->validate(
            collect($this->rules())->mapWithKeys(fn ($rule, $field) => ['form.'.$field => $rule])->all(),
            [],
            collect($this->labels())->mapWithKeys(fn ($label, $field) => ['form.'.$field => $label])->all(),
        )['form'] ?? [];

        $created = ! $this->isEditing();
        $record = DB::transaction(fn () => $this->persist($data, $created ? null : $this->record));

        $this->flashToast($this->savedMessage($created));
        $this->redirect($this->redirectTo($record), navigate: true);
    }

    /**
     * @return ?TModel
     */
    #[Computed]
    public function record(): ?Model
    {
        return $this->recordId ? $this->model()::query()->findOrFail($this->recordId) : null;
    }

    public function isEditing(): bool
    {
        return $this->recordId !== null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return array_fill_keys(array_keys($this->rules()), null);
    }

    /**
     * @param  TModel  $record
     * @return array<string, mixed>
     */
    protected function fillFrom(Model $record): array
    {
        return $record->only(array_keys($this->rules()));
    }

    /**
     * @return array<string, string>
     */
    protected function labels(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  ?TModel  $record
     * @return TModel
     */
    protected function persist(array $data, ?Model $record): Model
    {
        if ($record) {
            $record->update($data);

            return $record;
        }

        return $this->model()::create($data);
    }

    protected function savedMessage(bool $created): string
    {
        return $created ? __('Created') : __('Saved');
    }

    protected function authorizeForm(): void
    {
        $permission = $this->isEditing() ? $this->updatePermission : $this->createPermission;

        if ($permission !== null) {
            $this->authorizeTo($permission);

            return;
        }

        abort_unless($this->isEditing() ? Gate::allows('update', $this->record) : Gate::allows('create', $this->model()), 403);
    }
}
