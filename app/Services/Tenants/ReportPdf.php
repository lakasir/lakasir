<?php

namespace App\Services\Tenants;

use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdfWrapper;
use Illuminate\Http\Response;

/**
 * Renders a report service's data as a PDF.
 *
 * The four report controllers differed only by their service and their Blade
 * view, so the layout, the page numbering and the download behaviour live here
 * once.
 */
class ReportPdf
{
    /**
     * @param  array<string, mixed>  $data  everything the report service returned; the view reads what it needs
     */
    public function render(string $view, array $data, bool $download = false): Response
    {
        $pdf = $this->pdf($view, $data);

        $pdf->output();

        $pdf->getDomPDF()->getCanvas()
            ->page_text(720, 570, __('Page {PAGE_NUM} of {PAGE_COUNT}'), null, 10, [0, 0, 0]);

        return $download ? $pdf->download() : $pdf->stream();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function pdf(string $view, array $data): DomPdfWrapper
    {
        return Pdf::loadView($view, $data)->setPaper('a4', 'landscape');
    }
}
