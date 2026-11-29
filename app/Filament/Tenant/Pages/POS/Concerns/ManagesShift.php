<?php

namespace App\Filament\Tenant\Pages\POS\Concerns;

/**
 * Shift (cash drawer): open-shift gate, close shift with summary, shift report.
 * Views: pos/shift/*.
 *
 * Owner: shift area.
 */
trait ManagesShift
{
    public function mountShift(): void
    {
        //
    }

    /**
     * True when the store uses cash drawers and none is open: the page shows the
     * open-shift gate instead of the catalog.
     */
    public function needsShift(): bool
    {
        return false;
    }

    /** The menu offers "Close shift": a drawer is open and the user may close it. */
    public function canCloseShift(): bool
    {
        return false;
    }

    /** Menu → Close shift: reset the close-shift screen to its first step. */
    public function startCloseShift(): void
    {
        //
    }

    /** Re-read the drawer state (after a checkout refused for a closed drawer, etc.). */
    public function refreshShift(): void
    {
        //
    }
}
