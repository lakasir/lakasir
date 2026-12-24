<?php

namespace App\Livewire\App\Concerns;

/**
 * Open or close an <x-ui.sheet> from PHP. One sheet is open at a time; the
 * open one is the layout's Alpine `sheet` variable.
 */
trait ControlsSheets
{
    protected function openSheet(string $name): void
    {
        $this->dispatch('app-open-sheet', name: $name);
    }

    protected function closeSheet(): void
    {
        $this->dispatch('app-close-sheet');
    }
}
