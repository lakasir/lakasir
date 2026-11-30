<?php

namespace App\Filament\Tenant\Resources\MemberResource\RelationManagers;

use App\Filament\Tenant\Resources\SellingResource;
use App\Models\Tenants\Profile;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class SellingsRelationManager extends RelationManager
{
    protected static string $relationship = 'sellings';

    public function table(Table $table): Table
    {
        return $table
            ->recordUrl(fn (Selling $record) => SellingResource::getUrl('view', ['record' => $record]))
            ->defaultSort('date', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('code')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('date')
                    ->dateTime(timezone: Profile::get()->timezone)
                    ->translateLabel()
                    ->sortable(),
                Tables\Columns\TextColumn::make('user.name')
                    ->label(__('Cashier')),
                Tables\Columns\TextColumn::make('paymentMethod.name')
                    ->label(__('Payment method'))
                    ->default('-'),
                Tables\Columns\TextColumn::make('grand_total_price')
                    ->translateLabel()
                    ->sortable()
                    ->money(Setting::get('currency', 'IDR')),
                Tables\Columns\IconColumn::make('is_paid')
                    ->label(__('Paid'))
                    ->boolean(),
            ])
            ->paginated([10, 25, 50]);
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Transaction History');
    }
}
