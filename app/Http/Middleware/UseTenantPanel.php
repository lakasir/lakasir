<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Selects the Filament tenant panel for /app requests, so code shared with the
 * panel (Filament::auth(), can(), hasFeatureAndPermission(), CartItem::cashier(),
 * the receivable services, UseTimezoneAwareQuery) sees the same panel and guard.
 */
class UseTenantPanel
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Filament::getCurrentPanel()?->getId() !== 'tenant') {
            Filament::setCurrentPanel(Filament::getPanel('tenant'));
        }

        return $next($request);
    }
}
