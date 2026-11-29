<?php

namespace App\Filament\Tenant\Pages\POS\Concerns;

/**
 * Sales history and receipt: paid sales of this shift / today / a chosen day,
 * receipt view with reprint. Views: pos/history/*, pos/receipt/*.
 *
 * Owner: history area.
 */
trait BrowsesHistory
{
    public function mountHistory(): void
    {
        //
    }

    /** Menu → Sales history: load the default window (this shift, else today). */
    public function openHistory(): void
    {
        //
    }
}
