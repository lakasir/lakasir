<?php

namespace App\Livewire\App\Reports;

use App\Livewire\App\Screen;

/**
 * Filament Report page: the entry to the four reports, each listed only when
 * the user may generate it (the HasReportPageSidebar navigation).
 */
class Index extends Screen
{
    protected string|array|null $permission = 'access report';

    /**
     * @return array<int, array{route: string, label: string, description: string, icon: string}>
     */
    public function reports(): array
    {
        return collect(ReportScreen::types())
            ->filter(fn (array $report) => $this->allows($report['permission']))
            ->map(fn (array $report, string $type) => [
                'type' => $type,
                'route' => route('app.reports.'.$type),
                'label' => __($report['label']),
                'description' => __($report['description']),
                'icon' => 'heroicon-o-document-text',
            ])
            ->values()
            ->all();
    }

    public function render()
    {
        return view('livewire.app.reports.index')->title(__('Report'));
    }
}
