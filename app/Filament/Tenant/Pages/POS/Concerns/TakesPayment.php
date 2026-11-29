<?php

namespace App\Filament\Tenant\Pages\POS\Concerns;

/**
 * Payment flow: methods by type (cash / qr / other / credit), submit through
 * SellingService::checkout(), server-totals rejection, closed-drawer handling,
 * success screen. Views: pos/payment/*.
 *
 * Owner: payment area.
 */
trait TakesPayment
{
    public function mountPayment(): void
    {
        //
    }
}
