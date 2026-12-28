<?php

namespace App\Services\Tenants;

use App\Models\Tenants\Receivable;
use App\Models\Tenants\Selling;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The dashboard numbers, defined once for the API and the web widget so both
 * show the same thing.
 *
 * - revenue: what the shop keeps from its sales, credit sales included — the price after the
 *   line and order discounts and after the tax it has to hand over.
 * - gross profit: revenue minus what the goods cost.
 * - sales: how many paid sales.
 */
class DashboardService
{
    public function revenue(Carbon $start, Carbon $end): float
    {
        return $this->revenueOf($this->salesQuery($start, $end));
    }

    /**
     * The revenue, without tax, of the sales in this query.
     *
     * @param  Builder<Selling>  $sales
     */
    public function revenueOf(Builder $sales): float
    {
        return (float) $sales->clone()->reorder()->sum(DB::raw(
            'COALESCE(total_price, 0) - COALESCE(tax_price, 0) - COALESCE(total_discount_per_item, 0) - COALESCE(discount_price, 0)'
        ));
    }

    /**
     * What customers still owe, tax included, on the credit sales of this
     * window. Those sales are part of the revenue from the day they were made.
     */
    public function unpaid(Carbon $start, Carbon $end): float
    {
        return (float) Receivable::query()
            ->whereHas('selling', fn (Builder $query) => $query->soldBetween($start, $end))
            ->where('rest_receivable', '>', 0)
            ->sum('rest_receivable');
    }

    public function grossProfit(Carbon $start, Carbon $end): float
    {
        return $this->revenue($start, $end) - (float) $this->salesQuery($start, $end)->sum('total_cost');
    }

    public function sales(Carbon $start, Carbon $end): int
    {
        return $this->salesQuery($start, $end)->count();
    }

    /**
     * Percentage change against the same window one period earlier, 0 when
     * there is nothing to compare with.
     */
    public function percentageChange(float $current, float $previous): int
    {
        return $previous == 0.0 ? 0 : (int) round(($current - $previous) / $previous * 100);
    }

    private function salesQuery(Carbon $start, Carbon $end): Builder
    {
        return Selling::query()->isPaid()->soldBetween($start, $end);
    }
}
