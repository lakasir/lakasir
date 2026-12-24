<?php

namespace App\Livewire\App\Shift\Concerns;

use App\Services\MobileApp\Pos\PosShift;
use Livewire\Attributes\Renderless;

/**
 * Long-shift reminder (livewire.app.shift.partials.reminder): the view polls
 * app.shift.reminder (JSON) and snoozes through this action.
 */
trait RemindsShift
{
    #[Renderless]
    public function snoozeShiftReminder(int $minutes = 30): void
    {
        app(PosShift::class)->snooze($minutes);
    }
}
