<?php

namespace App\Livewire\App\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Bulk delete for a list screen (Filament's DeleteBulkAction), used next to
 * ConfirmsDeletion: a select mode, a confirm through the layout's confirm
 * host, then each selected record goes through the screen's own canDelete()
 * and performDelete(). Records the user may not delete, or that fail (still
 * referenced, business rule), are skipped and counted in the toast.
 *
 * View: `<x-ui.list-item selectable :selected="$this->isSelected($row->id)" wire:click="toggleSelected({{ $row->id }})">`
 * plus `<x-ui.selection-bar :count="count($selected)" />`.
 */
trait SelectsRows
{
    public bool $selecting = false;

    /** @var array<int, int> */
    public array $selected = [];

    public function toggleSelecting(): void
    {
        $this->selecting = ! $this->selecting && $this->canSelectRows();
        $this->selected = [];
    }

    public function toggleSelected(int $id): void
    {
        $this->selected = in_array($id, $this->selected, true)
            ? array_values(array_diff($this->selected, [$id]))
            : [
                ...$this->selected,
                $id,
            ];
    }

    public function isSelected(int $id): bool
    {
        return in_array($id, $this->selected, true);
    }

    /**
     * Bulk delete is offered unless the list only shows trashed records,
     * like Filament hides DeleteBulkAction under the "only trashed" filter.
     */
    public function canSelectRows(): bool
    {
        return (($this->filters ?? [])['trashed'] ?? '') !== 'only';
    }

    public function confirmDeleteSelected(): void
    {
        if ($this->selected === []) {
            return;
        }

        $this->dispatch('app-confirm',
            component: $this->getId(),
            method: 'deleteSelected',
            params: [],
            title: __('Delete :count selected?', ['count' => count($this->selected)]),
            message: __('This cannot be undone.'),
            confirmLabel: __('Delete'),
            danger: true,
        );
    }

    public function deleteSelected(): void
    {
        $ids = $this->selected;
        $records = $ids === [] ? collect() : $this->deletableQuery()->whereKey($ids)->get();
        $deleted = 0;
        $errors = [];

        foreach ($records as $record) {
            if (! $this->canDelete($record)) {
                $errors[] = __('You are not allowed to delete this record.');

                continue;
            }

            $error = $this->attemptDelete($record);

            if ($error === null) {
                $deleted++;
            } else {
                $errors[] = $error;
            }
        }

        $this->selected = [];
        $this->selecting = false;

        if (method_exists($this, 'forgetRows')) {
            $this->forgetRows();
        }

        $this->afterDeleteSelected($deleted);

        if ($errors === []) {
            $this->dispatch('app-toast', message: __(':count deleted', ['count' => $deleted]), type: 'success');

            return;
        }

        $message = count(array_unique($errors)) === 1 && $deleted === 0
            ? $errors[0]
            : __(':deleted deleted, :failed could not be deleted', [
                'deleted' => $deleted,
                'failed' => count($errors),
            ]);

        $this->dispatch('app-toast', message: $message, type: 'danger');
    }

    protected function afterDeleteSelected(int $deleted): void {}

    abstract protected function canDelete(Model $record): bool;

    abstract protected function attemptDelete(Model $record): ?string;
}
