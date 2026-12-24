<?php

namespace App\Livewire\App\Shift;

use App\Livewire\App\Pos\PosScreen;

/**
 * Open-shift gate (POS v2 shift/gate): shown while the store uses cash drawers and none
 * is open. With open cash drawer: count the starting cash; without: ask a supervisor.
 */
class Open extends PosScreen
{
    public function mount(): void
    {
        if (! $this->shift->needsShift()) {
            $this->redirect(route('app.pos'), navigate: true);
        }
    }

    public function openShift(float|int|string|null $cash = null): void
    {
        $this->authorizeTo('open cash drawer');

        $opened = $this->shift->open($this->cart->money($cash));

        $this->flashToast($opened ? __('Shift opened') : __('Someone already opened the shift'), $opened ? 'success' : 'info');
        $this->redirect(route('app.pos'), navigate: true);
    }

    public function refreshShift(): void
    {
        if (! $this->shift->needsShift()) {
            $this->redirect(route('app.pos'), navigate: true);

            return;
        }

        $this->toast(__('The shift is still closed.'), 'info');
    }

    public function render()
    {
        return view('livewire.app.shift.open')->title(__('Start a shift'));
    }
}
