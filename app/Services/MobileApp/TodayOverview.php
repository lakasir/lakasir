<?php

namespace App\Services\MobileApp;

use App\Livewire\App\Support\Access;
use App\Models\Tenants\Profile;
use App\Models\Tenants\Selling;
use App\Models\Tenants\SellingDetail;
use App\Services\Tenants\DashboardService;
use Illuminate\Support\Carbon;

/**
 * Today's numbers of the Filament SellingOverview widget, shared by the mobile
 * dashboard and the sales list: revenue against yesterday, sales count and
 * discounts. Each one is null when the user lacks the widget's permission.
 */
class TodayOverview
{
    public function __construct(private DashboardService $dashboard) {}

    /**
     * @return array{today: float, yesterday: float, percentage: int, trend: string}|null
     */
    public function revenue(): ?array
    {
        if (! Access::allows('read revenue overview')) {
            return null;
        }

        $startOfDay = now($this->timezone())->startOfDay();
        $yesterday = (float) $this->dashboard->revenue($startOfDay->copy()->subDay(), $startOfDay->copy());
        $today = (float) $this->dashboard->revenue($startOfDay->copy(), $startOfDay->copy()->addDay());

        return [
            'today' => $today,
            'yesterday' => $yesterday,
            'percentage' => $yesterday ? (int) round(($today - $yesterday) / $yesterday * 100) : 0,
            'trend' => ['down', 'flat', 'up'][($today <=> $yesterday) + 1],
        ];
    }

    public function salesToday(): ?int
    {
        if (! Access::allows('read sales overview')) {
            return null;
        }

        $today = now(Profile::get()->timezone)->startOfDay()->format('Y-m-d H:i:s e');

        return Selling::whereDate('date', Carbon::parse($today)->setTimezone(Profile::get()->timezone ?? 'UTC'))->count();
    }

    public function discountToday(): ?float
    {
        if (! Access::allows('read sales overview')) {
            return null;
        }

        $today = now(Profile::get()->timezone)->startOfDay()->format('Y-m-d H:i:s e');
        $start = Carbon::parse($today)->setTimezone('UTC');
        $end = $start->copy()->addDay();
        $inWindow = fn ($query) => $query->whereBetween('date', [
            $start,
            $end,
        ]);

        return (float) Selling::where($inWindow)->sum('discount_price')
            + (float) SellingDetail::whereHas('selling', $inWindow)->sum('discount_price');
    }

    private function timezone(): string
    {
        return Profile::get()->timezone ?? config('app.timezone');
    }
}
