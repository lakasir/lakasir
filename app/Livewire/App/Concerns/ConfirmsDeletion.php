<?php

namespace App\Livewire\App\Concerns;

use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Delete with a confirm sheet: `wire:click="confirmDelete({{ $row->id }}, @js($row->name))"`
 * opens the layout's confirm sheet, which calls deleteRecord() on this component.
 *
 * Permission: `$deletePermission` when set, else the model policy's delete(). A list
 * that offers no delete sets `$deletes = false`: deleteRecord() is public all the same.
 * The record is looked up through deletableQuery() (the list query by default).
 * A DomainException or ValidationException becomes a red toast with its message;
 * an integrity constraint violation (the record is still referenced) becomes a
 * red toast with a generic "still used elsewhere" message.
 *
 * @template TModel of Model
 */
trait ConfirmsDeletion
{
    public function confirmDelete(int|string $id, ?string $label = null): void
    {
        $this->dispatch('app-confirm',
            component: $this->getId(),
            method: 'deleteRecord',
            params: [$id],
            title: $label ? __('Delete :name?', ['name' => $label]) : __('Delete this item?'),
            message: __('This cannot be undone.'),
            confirmLabel: __('Delete'),
            danger: true,
        );
    }

    public function deleteRecord(int|string $id): void
    {
        $record = $this->deletableQuery()->findOrFail($id);

        abort_unless($this->canDelete($record), 403);

        $error = $this->attemptDelete($record);

        if ($error !== null) {
            $this->dispatch('app-toast', message: $error, type: 'danger');

            return;
        }

        $this->dispatch('app-toast', message: __('Deleted'), type: 'success');
        $this->afterDelete($record);
    }

    /**
     * Run performDelete() and return the user-facing error, or null on success.
     *
     * @param  TModel  $record
     */
    protected function attemptDelete(Model $record): ?string
    {
        try {
            $this->performDelete($record);
        } catch (DomainException|ValidationException $e) {
            return $e->getMessage();
        } catch (QueryException $e) {
            if (! static::isIntegrityViolation($e)) {
                throw $e;
            }

            return __('This record is still used elsewhere and cannot be deleted.');
        }

        return null;
    }

    protected static function isIntegrityViolation(QueryException $e): bool
    {
        return str_starts_with((string) $e->getCode(), '23')
            || str_starts_with((string) ($e->errorInfo[0] ?? ''), '23');
    }

    /**
     * @return Builder<TModel>
     */
    protected function deletableQuery(): Builder
    {
        return $this->query();
    }

    /**
     * @param  TModel  $record
     */
    protected function canDelete(Model $record): bool
    {
        if (property_exists($this, 'deletes') && ! $this->deletes) {
            return false;
        }

        $permission = property_exists($this, 'deletePermission') ? $this->deletePermission : null;

        return $permission ? (bool) auth()->user()?->can($permission) : Gate::allows('delete', $record);
    }

    /**
     * @param  TModel  $record
     */
    protected function performDelete(Model $record): void
    {
        $record->delete();
    }

    /**
     * @param  TModel  $record
     */
    protected function afterDelete(Model $record): void
    {
        if (method_exists($this, 'forgetRows')) {
            $this->forgetRows();
        }
    }
}
