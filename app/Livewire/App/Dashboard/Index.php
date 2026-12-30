<?php

namespace App\Livewire\App\Dashboard;

use App\Livewire\App\Screen;
use App\Livewire\App\Support\LocalDay;
use App\Models\Tenants\Product;
use App\Models\Tenants\SellingDetail;
use App\Services\MobileApp\TodayOverview;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;

/**
 * The Filament dashboard (Pages\Dashboard) for phones: the SellingOverview
 * stats, today's best-selling products and the products about to expire.
 * Same numbers, same permissions as the widgets.
 */
class Index extends Screen
{
    /**
     * @return array{today: float, yesterday: float, percentage: int, trend: string}|null
     */
    #[Computed]
    public function revenue(): ?array
    {
        return app(TodayOverview::class)->revenue();
    }

    #[Computed]
    public function unpaidToday(): ?float
    {
        return app(TodayOverview::class)->unpaidToday();
    }

    #[Computed]
    public function salesToday(): ?int
    {
        return app(TodayOverview::class)->salesToday();
    }

    #[Computed]
    public function discountToday(): ?float
    {
        return app(TodayOverview::class)->discountToday();
    }

    /**
     * @return ?Collection<int, SellingDetail> null without the permission
     */
    #[Computed]
    public function bestSelling(): ?Collection
    {
        if (! $this->allows('read sales overview')) {
            return null;
        }

        return SellingDetail::query()
            ->select('product_id', DB::raw('SUM(qty) as total_qty'))
            ->whereHas('selling', fn ($query) => $query
                ->soldBetween(LocalDay::start(LocalDay::today()), LocalDay::end(LocalDay::today())))
            ->groupBy('product_id')
            ->orderByDesc('total_qty')
            ->limit(5)
            ->with('product')
            ->get();
    }

    /**
     * @return Collection<int, Product>
     */
    #[Computed]
    public function expiring(): Collection
    {
        return Product::nearestExpiredProduct()->limit(10)->get();
    }

    public function render()
    {
        return view('livewire.app.dashboard.index')->title(__('Dashboard'));
    }
}
