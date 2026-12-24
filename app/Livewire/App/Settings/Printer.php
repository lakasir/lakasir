<?php

namespace App\Livewire\App\Settings;

use App\Livewire\App\Screen;

/**
 * Port of the Filament Printer page. The printer lives in the browser's
 * localStorage ("printer"), shared with the POS; the server only validates.
 */
class Printer extends Screen
{
    protected string|array|null $permission = 'access printer';

    /** @var array<string, mixed> */
    public array $data = [
        'header' => null,
        'name' => null,
        'driver' => 'usb',
        'paperWidth' => '58mm',
        'printer' => null,
        'printerId' => null,
        'footer' => null,
    ];

    public function validateInput(): bool
    {
        $browser = ($this->data['driver'] ?? null) === 'browser';

        $this->validate([
            'data.name' => ['required', 'string'],
            'data.driver' => ['required', 'in:usb,bluetooth,browser'],
            'data.paperWidth' => ['required', 'in:58mm,80mm'],
            'data.printer' => [$browser ? 'nullable' : 'required'],
        ], [], [
            'data.name' => __('Name'),
            'data.driver' => __('Driver'),
            'data.paperWidth' => __('Paper width'),
            'data.printer' => __('Printer'),
        ]);

        return true;
    }

    public function render()
    {
        return view('livewire.app.settings.printer')->title(__('Printer'));
    }
}
