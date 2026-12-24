<?php

namespace App\Livewire\App\Reports;

/**
 * Filament SellingReport page.
 */
class SellingReport extends ReportScreen
{
    protected string|array|null $permission = 'generate selling report';

    public function type(): string
    {
        return 'selling';
    }
}
