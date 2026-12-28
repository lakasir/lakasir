<?php

namespace App\Filament\Tenant\Widgets;

use App\Models\Tenants\Profile;
use App\Models\Tenants\SellingDetail;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Support\Facades\DB;

class TodaysBestSellingProduct extends BaseWidget
{
    public static function canView(): bool
    {
        return can('read sales overview');
    }

    public function table(Table $table): Table
    {
        $startDate = now(Profile::currentTimezone())->startOfDay();
        $endDate = $startDate->copy()->addDay();

        $bestSellingProduct = SellingDetail::query()
            ->select(
                'product_id',
                DB::raw('MIN(id) as id'),
                DB::raw('SUM(qty) as total_qty')
            )
            ->whereHas('selling', function ($query) use ($startDate, $endDate) {
                $query->soldBetween($startDate, $endDate);
            })
            ->limit(5)
            ->groupBy('product_id')
            ->orderBy('total_qty', 'desc')
            ->with('product');

        return $table
            ->query(
                $bestSellingProduct
            )
            ->columns([
                TextColumn::make('product.name')
                    ->translateLabel(),
                TextColumn::make('total_qty')
                    ->translateLabel(),
            ])
            ->paginated(false);
    }
}
