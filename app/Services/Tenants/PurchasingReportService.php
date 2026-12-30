<?php

namespace App\Services\Tenants;

use App\Constants\PurchasingStatus;
use App\Models\Tenants\About;
use App\Models\Tenants\Purchasing;
use App\Services\Tenants\Traits\ReportPeriod;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Number;

class PurchasingReportService
{
    use ReportPeriod;

    public function generate(array $data)
    {
        $about = About::first();
        [$startDate, $endDate] = $this->period($data);

        $header = [
            'shop_name' => $about?->shop_name,
            'shop_location' => $about?->shop_location,
            'business_type' => $about?->business_type,
            'owner_name' => $about?->owner_name,
            'start_date' => $startDate->format('d F Y'),
            'end_date' => $endDate->copy()->subDay()->format('d F Y'),
        ];

        $reports = [];
        /** @var Collection<Purchasing> $purchasings */
        $purchasings = Purchasing::query()
            ->with([
                'stocks.product' => fn ($query) => $query->withoutGlobalScope(SoftDeletingScope::class),
                'supplier' => fn ($query) => $query->withoutGlobalScope(SoftDeletingScope::class),
            ])
            ->where('status', PurchasingStatus::approved)
            ->whereBetween('date', [$startDate->toDateString(), $endDate->copy()->subDay()->toDateString()])
            ->orderBy('id')
            // Paged, so a year of purchases is not one big load.
            ->lazyById(200, 'purchasings.id');

        $grand_total_initial_price = 0;
        $grand_total_selling_price = 0;
        foreach ($purchasings as $key => $purchasing) {
            $subtotal_total_initial_price = 0;
            $subtotal_total_selling_price = 0;
            $reports[$key] = [
                'supplier' => $purchasing->supplier->name,
                'date' => $purchasing->date,
                'subtotal_total_initial_price' => 0,
                'subtotal_total_selling_price' => 0,
                'stocks' => [],
            ];

            foreach ($purchasing->stocks as $keyS => $stock) {
                $reports[$key]['stocks'][$keyS] = [
                    'product_name' => $stock->product->name,
                    'product_unit' => $stock->product->unit,
                    'init_stock' => $stock->init_stock,
                    'initial_price' => Number::format($stock->initial_price),
                    'total_initial_price' => Number::format($stock->total_initial_price),
                    'selling_price' => Number::format($stock->selling_price),
                    'total_selling_price' => Number::format($stock->total_selling_price),
                ];
                $subtotal_total_initial_price += $stock->total_initial_price;
                $subtotal_total_selling_price += $stock->total_selling_price;
            }
            $reports[$key]['subtotal_total_initial_price'] = Number::format($subtotal_total_initial_price);
            $reports[$key]['subtotal_total_selling_price'] = Number::format($subtotal_total_selling_price);
            $grand_total_initial_price += $subtotal_total_initial_price;
            $grand_total_selling_price += $subtotal_total_selling_price;
        }

        $footer = [
            'grand_total_initial_price' => Number::format($grand_total_initial_price),
            'grand_total_selling_price' => Number::format($grand_total_selling_price),
        ];

        return [
            'reports' => $reports,
            'footer' => $footer,
            'header' => $header,
        ];
    }
}
