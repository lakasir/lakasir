<?php

namespace App\Livewire\App\Concerns;

/**
 * Toasts are shown by the layout's toast host (window event `app-toast`).
 * Use flashToast() before a redirect: the next page shows it.
 */
trait DispatchesToasts
{
    protected function toast(string $message, string $type = 'success'): void
    {
        $this->dispatch('app-toast', message: $message, type: $type);
    }

    protected function toastError(string $message): void
    {
        $this->toast($message, 'danger');
    }

    protected function flashToast(string $message, string $type = 'success'): void
    {
        session()->flash('app-toast', [
            'message' => $message,
            'type' => $type,
        ]);
    }
}
