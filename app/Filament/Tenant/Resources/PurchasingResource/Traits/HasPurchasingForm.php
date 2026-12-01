<?php

namespace App\Filament\Tenant\Resources\PurchasingResource\Traits;

use App\Models\Tenants\Product;
use App\Models\Tenants\Setting;
use App\Models\Tenants\Stock;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Set;
use Filament\Support\RawJs;
use Illuminate\Database\Eloquent\Builder;

trait HasPurchasingForm
{
    public function get($product = 'stocks.product'): array
    {
        return [
            Select::make('product_id')
                ->translateLabel()
                ->native(false)
                ->placeholder(__('Search...'))
                ->relationship(
                    name: $product,
                    titleAttribute: 'name',
                    modifyQueryUsing: fn (Builder $query, ?string $search) => $query->when(
                        filled($search),
                        fn (Builder $query) => $query->where(function (Builder $query) use ($search) {
                            $query->where('sku', 'like', "%{$search}%")
                                ->orWhere('name', 'like', "%{$search}%")
                                ->orWhereHas('barcodes', fn (Builder $barcodes) => $barcodes
                                    ->where('code', 'like', "%{$search}%")
                                    ->where('is_active', true));
                        })
                    )
                )
                ->searchable()
                ->live()
                ->afterStateUpdated(function (Set $set, ?string $state) {
                    $product = Product::find($state);
                    if ($product) {
                        $set('initial_price', $product->initial_price);
                        $set('selling_price', $product->selling_price);
                    }
                }),
            ...Stock::form(),
            TextInput::make('total_initial_price')
                ->prefix(Setting::get('currency', 'IDR'))
                ->mask(RawJs::make('$money($input)'))
                ->stripCharacters(',')
                ->numeric()
                ->readOnly(),
            TextInput::make('total_selling_price')
                ->live()
                ->prefix(Setting::get('currency', 'IDR'))
                ->mask(RawJs::make('$money($input)'))
                ->stripCharacters(',')
                ->numeric()
                ->readOnly(),
        ];
    }
}
