<?php

namespace App\Livewire\App\Reports;

use App\Livewire\App\Concerns\SecuresInitialPrice;
use App\Livewire\App\Screen;
use App\Livewire\App\Support\LocalDay;
use App\Services\Tenants\CashierReportService;
use App\Services\Tenants\ProductReportService;
use App\Services\Tenants\PurchasingReportService;
use App\Services\Tenants\SellingReportService;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * One Filament report page (SellingReport, ProductReport, CashierReport,
 * PurchasingReport): a date window, the on-screen report from the same
 * service, and the PDF from ReportController (the /member/{type}-report/generate
 * route, same permission).
 */
abstract class ReportScreen extends Screen
{
    use SecuresInitialPrice;

    #[Url(as: 'from', except: '')]
    public string $startDate = '';

    #[Url(as: 'until', except: '')]
    public string $endDate = '';

    public int $limit = 30;

    abstract public function type(): string;

    /**
     * @return array<string, array{label: string, description: string, permission: string, service: class-string}>
     */
    public static function types(): array
    {
        return [
            'selling' => ['label' => 'Selling Report', 'tab' => 'Selling', 'description' => 'Every item sold, with discounts, profit and sales channels.', 'permission' => 'generate selling report', 'service' => SellingReportService::class],
            'product' => ['label' => 'Product Report', 'tab' => 'Product', 'description' => 'Quantity, revenue and profit per product.', 'permission' => 'generate product report', 'service' => ProductReportService::class],
            'cashier' => ['label' => 'Cashier Report', 'tab' => 'Cashier', 'description' => 'Every transaction with its cashier and items.', 'permission' => 'generate cashier report', 'service' => CashierReportService::class],
            'purchasing' => ['label' => 'Purchasing Report', 'tab' => 'Purchasing', 'description' => 'Stock purchased per supplier, at cost and selling price.', 'permission' => 'generate purchasing report', 'service' => PurchasingReportService::class],
        ];
    }

    public function mount(): void
    {
        $today = LocalDay::today();
        $this->startDate = $this->startDate !== '' ? $this->startDate : $today;
        $this->endDate = $this->endDate !== '' ? $this->endDate : $today;
    }

    public function label(): string
    {
        return __(static::types()[$this->type()]['label']);
    }

    public function generate(): void
    {
        $this->validateDates();
        $this->limit = 30;
        unset($this->report);
    }

    public function showMore(): void
    {
        $this->limit += 30;
    }

    public function downloadPdf(): void
    {
        $this->validateDates();

        $this->redirect(route($this->type().'-report.generate', $this->dates()));
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function report(): ?array
    {
        if (Validator::make($this->dates(), $this->dateRules())->fails()) {
            return null;
        }

        return app(static::types()[$this->type()]['service'])->generate($this->dates());
    }

    /**
     * @return array{start_date: string, end_date: string}
     */
    protected function dates(): array
    {
        return [
            'start_date' => $this->startDate,
            'end_date' => $this->endDate,
        ];
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function dateRules(): array
    {
        return [
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ];
    }

    protected function validateDates(): void
    {
        $this->validate(
            [
                'startDate' => ['required', 'date'],
                'endDate' => ['required', 'date', 'after_or_equal:startDate'],
            ],
            [],
            [
                'startDate' => __('Start date'),
                'endDate' => __('End date'),
            ],
        );
    }

    public function render()
    {
        return view('livewire.app.reports.report')->title($this->label());
    }
}
