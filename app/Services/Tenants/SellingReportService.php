<?php

namespace App\Services\Tenants;

use App\Enums\SalesChannel;
use App\Models\Tenants\About;
use App\Models\Tenants\Profile;
use App\Models\Tenants\Selling;
use App\Models\Tenants\SellingDetail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

class SellingReportService
{
    public function generate(array $data)
    {
        $timezone = $this->timezone();
        $about = About::first();
        // A missing date (the API allows null) means today, not a 500.
        $startDate = Carbon::parse($data['start_date'] ?? now()->toDateString(), $timezone)->setTimezone('UTC');
        $endDate = Carbon::parse($data['end_date'] ?? now()->toDateString(), $timezone)->addDay()->setTimezone('UTC');

        // Paged (and eager-loading each page's lines) instead of holding the
        // whole window — a year of sales — in memory at once.
        $sellings = Selling::query()
            ->select()
            ->with(
                'sellingDetails:id,selling_id,product_id,qty,price,cost,discount_price',
                'sellingDetails.product:id,name,initial_price,selling_price,sku',
                'user:id,name,email'
            )
            ->when(! empty($data['start_date']) && ! empty($data['end_date']), function (Builder $query) use ($startDate, $endDate) {
                $query->whereBetween('date', [$startDate, $endDate]);
            })
            // lazyByIdDesc pages by id, newest first, and owns the ordering:
            // mixing it with an orderBy on another column (created_at) made the
            // cursor skip rows, and the third argument is the *result key*
            // (`id`), not the qualified column.
            ->lazyByIdDesc(200, 'id');

        $header = [
            'shop_name' => $about?->shop_name,
            'shop_location' => $about?->shop_location,
            'business_type' => $about?->business_type,
            'owner_name' => $about?->owner_name,
            'start_date' => $startDate->copy()->setTimezone($timezone)->format('d F Y'),
            'end_date' => $endDate->copy()->subDay()->setTimezone($timezone)->format('d F Y'),
        ];
        $reports = [];

        $totalQty = 0;
        $totalCost = 0;
        $totalGross = 0;
        $totalNet = 0;
        $totalGrossProfit = 0;
        $totalDiscount = 0;
        $totalDiscountPerItem = 0;
        $totalNetProfitBeforeDiscountSelling = 0;
        $totalNetProfitAfterDiscountSelling = 0;
        $totalFee = 0;
        $channels = [];

        /** @var Selling $selling */
        foreach ($sellings as $selling) {
            $channel = $selling->channel?->value ?? SalesChannel::Direct->value;
            $fee = (float) ($selling->fee ?? 0);
            $gross = (float) $selling->grand_total_price;
            $channels[$channel] ??= ['channel' => $channel, 'name' => $selling->channel?->label() ?? SalesChannel::Direct->label(), 'count' => 0, 'gross' => 0.0, 'fee' => 0.0];
            $channels[$channel]['count']++;
            $channels[$channel]['gross'] += $gross;
            $channels[$channel]['fee'] += $fee;
            $totalFee += $fee;

            $totalDiscountPerItemTemp = 0;
            $totalBeforeDiscountPerSelling = 0;
            $totalAfterDiscountPerSelling = 0;
            $totalNetProfitPerSelling = 0;
            $totalGrossProfitPerSelling = 0;
            $totalCostPerSelling = 0;
            $totalQtyPerSelling = 0;

            /** @var SellingDetail $detail */
            foreach ($selling->sellingDetails as $detail) {
                $totalDiscountPerItemTemp += ($detail->discount_price ?? 0);
                $totalBeforeDiscountPerSelling += $detail->price;
                $totalAfterDiscountPerSelling += ($detail->price - ($detail->discount_price ?? 0));
                $totalNetProfitPerSelling += (($detail->price - $detail->cost) - ($detail->discount_price ?? 0));
                $totalGrossProfitPerSelling += ($detail->price - $detail->cost);
                $totalCostPerSelling += $detail->cost;
                $totalQtyPerSelling += $detail->qty;

                $reports[] = [
                    'code' => $selling->code,
                    'channel' => $selling->channel?->label() ?? SalesChannel::Direct->label(),
                    'sku' => $detail->product->sku,
                    'name' => $detail->product->name,
                    // qty 0 cannot happen through checkout, but a legacy row must not crash the report.
                    'selling_price' => $this->formatCurrency($detail->qty > 0 ? $detail->price / $detail->qty : $detail->price),
                    'selling' => $this->formatCurrency($detail->price - ($detail->discount_price ?? 0)),
                    'discount_price' => $this->formatCurrency($detail->discount_price ?? 0),
                    'initial_price' => $this->formatCurrency($detail->qty > 0 ? $detail->cost / $detail->qty : $detail->cost),
                    'qty' => $detail->qty,
                    'cost' => $detail->cost,
                    'total_after_discount' => $this->formatCurrency($detail->price - ($detail->discount_price ?? 0)),
                    'net_profit' => $this->formatCurrency(($detail->price - ($detail->discount_price ?? 0)) - $detail->cost),
                    'gross_profit' => $this->formatCurrency($detail->price - $detail->cost),
                ];
            }

            $totalCost += $totalCostPerSelling;
            $totalDiscount += ($selling->discount_price ?? 0);
            $totalGross += $totalBeforeDiscountPerSelling;
            $totalNet += $totalAfterDiscountPerSelling;
            $totalNetProfitBeforeDiscountSelling += $totalNetProfitPerSelling;
            $totalNetProfitAfterDiscountSelling += ($totalNetProfitPerSelling - ($selling->discount_price ?? 0));
            $totalGrossProfit += $totalGrossProfitPerSelling;
            $totalDiscountPerItem += $totalDiscountPerItemTemp;
            $totalQty += $totalQtyPerSelling;
        }

        $footer = [
            'total_cost' => $this->formatCurrency($totalCost),
            'total_gross' => $this->formatCurrency($totalGross),
            'total_net' => $this->formatCurrency($totalNet - $totalDiscount),
            'total_net_price_after_discount_per_item' => $this->formatCurrency($totalNet),
            'total_net_price_after_discount_selling' => $this->formatCurrency($totalNet - $totalDiscount),
            'total_discount' => $this->formatCurrency($totalDiscount),
            'total_discount_per_item' => $this->formatCurrency($totalDiscountPerItem),
            'total_gross_profit' => $this->formatCurrency($totalGross - $totalCost),
            'total_net_profit_before_discount_selling' => $this->formatCurrency($totalNet - $totalCost),
            'total_net_profit_after_discount_selling' => $this->formatCurrency($totalNet - $totalDiscount - $totalCost),
            'total_net_profit_after_fee' => $this->formatCurrency($totalNet - $totalDiscount - $totalCost - $totalFee),
            'total_fee' => $this->formatCurrency($totalFee),
            'total_qty' => $totalQty,
        ];

        $channelSummary = array_values($channels);
        usort($channelSummary, fn (array $a, array $b): int => $b['gross'] <=> $a['gross']);
        $channelSummary = array_map(fn (array $row): array => [
            'channel' => $row['channel'],
            'name' => $row['name'],
            'count' => $row['count'],
            'gross' => $this->formatCurrency($row['gross']),
            'fee' => $this->formatCurrency($row['fee']),
            'net' => $this->formatCurrency($row['gross'] - $row['fee']),
        ], $channelSummary);

        return [
            'reports' => $reports,
            'footer' => $footer,
            'channels' => $channelSummary,
            'header' => $header,
        ];
    }

    private function formatCurrency($value)
    {
        return Number::format($value);
    }

    /**
     * The cashier's time zone, falling back to the app's when the profile has
     * none (a fresh tenant, or a request without a signed-in user).
     */
    private function timezone(): string
    {
        return Profile::get()->timezone ?? config('app.timezone');
    }
}
