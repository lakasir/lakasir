<?php

namespace App\Livewire\App\Reports;

/**
 * Filament CashierReport page.
 */
class CashierReport extends ReportScreen
{
    protected string|array|null $permission = 'generate cashier report';

    public function type(): string
    {
        return 'cashier';
    }
}
