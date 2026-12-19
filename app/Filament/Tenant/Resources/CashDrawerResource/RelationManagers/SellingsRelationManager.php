<?php

namespace App\Filament\Tenant\Resources\CashDrawerResource\RelationManagers;

use App\Filament\Tenant\Resources\SellingResource;
use App\Models\Tenants\Profile;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use Filament\Facades\Filament;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SellingsRelationManager extends RelationManager
{
    protected static string $relationship = 'sellings';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Filament::auth()->user()?->can('read selling') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordUrl(fn (Selling $record) => SellingResource::getUrl('view', ['record' => $record]))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'paymentMethod'])->where('is_paid', true))
            ->defaultSort('date', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('code')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('date')
                    ->dateTime(timezone: Profile::get()->timezone ?: config('app.timezone'))
                    ->translateLabel()
                    ->sortable(),
                Tables\Columns\TextColumn::make('user.name')
                    ->label(__('Cashier')),
                Tables\Columns\TextColumn::make('paymentMethod.name')
                    ->label(__('Payment method'))
                    ->default('-'),
                Tables\Columns\TextColumn::make('received')
                    ->label(__('Received'))
                    ->state(fn (Selling $record): float => (float) $record->payed_money - (float) $record->money_changes)
                    ->money(fn (): string => (string) Setting::get('currency', 'IDR')),
                Tables\Columns\TextColumn::make('grand_total_price')
                    ->translateLabel()
                    ->sortable()
                    ->money(fn (): string => (string) Setting::get('currency', 'IDR')),
            ]);
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Transaction History');
    }
}
