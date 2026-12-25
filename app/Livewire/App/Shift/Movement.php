<?php

namespace App\Livewire\App\Shift;

use App\Livewire\App\Pos\PosScreen;

/**
 * Cash in / out (POS v2 shift/movement, Cashier v1 cash movement): money put in or taken out of the
 * open drawer outside a sale. Local-first like the cashier: the screen (Alpine.data('appCash'),
 * resources/js/mobile/offline/cash.js) renders the shift's movements and the till from IndexedDB and
 * records through the outbox (sent right away online, later offline) to POST app.offline.cash-movements
 * (OfflineCashMovements → CashDrawerService::recordMovement()). The service worker keeps this page
 * for offline use.
 */
class Movement extends PosScreen
{
    protected string|array|null $permission = [
        'create selling',
        'movement cash drawer',
    ];

    public function mount(): void
    {
        if (! $this->shift->openDrawer()) {
            $this->flashToast(__('No shift is open.'), 'info');
            $this->redirect(route('app.pos'), navigate: true);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function cashOptions(): array
    {
        return [
            'urls' => [
                'pos' => route('app.pos'),
                'shift' => route('app.shift.open'),
            ],
        ];
    }

    public function render()
    {
        return view('livewire.app.shift.movement')->title(__('Cash in / out'));
    }
}
