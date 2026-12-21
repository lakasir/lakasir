<?php

namespace App\Filament\Tenant\Resources\CashDrawerResource\RelationManagers;

use App\Enums\CashMovementType;
use App\Models\Tenants\Profile;
use App\Models\Tenants\Setting;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MovementsRelationManager extends RelationManager
{
    protected static string $relationship = 'movements';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('createdBy'))
            ->defaultSort('created_at', 'asc')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('Time'))
                    ->dateTime(timezone: Profile::get()->timezone ?: config('app.timezone'))
                    ->sortable(),
                Tables\Columns\TextColumn::make('type')
                    ->label(__('Type'))
                    ->badge()
                    ->formatStateUsing(fn (CashMovementType $state): string => $state->label()),
                Tables\Columns\TextColumn::make('amount')
                    ->label(__('Amount'))
                    ->money(fn (): string => (string) Setting::get('currency', 'IDR'))
                    ->sortable(),
                Tables\Columns\TextColumn::make('reason')
                    ->label(__('Reason'))
                    ->searchable(),
                Tables\Columns\TextColumn::make('createdBy.name')
                    ->label(__('Recorded by'))
                    ->placeholder('-'),
            ]);
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Cash in / out');
    }
}
