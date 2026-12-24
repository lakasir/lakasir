<?php

namespace App\Livewire\App\Reports;

/**
 * Filament PurchasingReport page.
 */
class PurchasingReport extends ReportScreen
{
    protected string|array|null $permission = 'generate purchasing report';

    public function type(): string
    {
        return 'purchasing';
    }
}
