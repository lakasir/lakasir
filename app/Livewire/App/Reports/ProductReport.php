<?php

namespace App\Livewire\App\Reports;

/**
 * Filament ProductReport page.
 */
class ProductReport extends ReportScreen
{
    protected string|array|null $permission = 'generate product report';

    public function type(): string
    {
        return 'product';
    }
}
