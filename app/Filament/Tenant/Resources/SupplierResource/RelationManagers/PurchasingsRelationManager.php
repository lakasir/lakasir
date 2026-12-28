<?php

namespace App\Filament\Tenant\Resources\SupplierResource\RelationManagers;

use App\Constants\PurchasingStatus;
use App\Filament\Tenant\Resources\PurchasingResource;
use App\Models\Tenants\Profile;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Setting;
use App\Models\Tenants\Supplier;
use App\Services\Tenants\InitialPriceLock;
use Filament\Facades\Filament;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class PurchasingsRelationManager extends RelationManager
{
    protected static string $relationship = 'purchasings';

    public static function canViewForRecord(Model|Supplier $ownerRecord, string $pageClass): bool
    {
        return Filament::auth()->user()?->can('read purchasing') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordUrl(fn (Purchasing $record) => PurchasingResource::getUrl('view', ['record' => $record]))
            ->defaultSort('date', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('number')
                    ->translateLabel()
                    ->searchable(),
                Tables\Columns\TextColumn::make('date')
                    ->translateLabel()
                    ->dateTime(timezone: Profile::currentTimezone())
                    ->sortable(),
                Tables\Columns\TextColumn::make('due_date')
                    ->translateLabel()
                    ->date(),
                Tables\Columns\TextColumn::make('total_initial_price')
                    ->hidden(fn (): bool => InitialPriceLock::locked())
                    ->translateLabel()
                    ->money(Setting::get('currency', 'IDR')),
                Tables\Columns\TextColumn::make('payment_status')
                    ->badge()
                    ->formatStateUsing(fn (bool $state) => $state ? __('Paid') : __('Unpaid'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        PurchasingStatus::pending => 'gray',
                        PurchasingStatus::reviewing => 'warning',
                        PurchasingStatus::approved => 'success',
                    })
                    ->translateLabel(),
            ]);
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Purchasing History');
    }
}
