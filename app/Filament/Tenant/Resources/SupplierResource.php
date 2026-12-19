<?php

namespace App\Filament\Tenant\Resources;

use App\Filament\Tenant\Resources\SupplierResource\Pages;
use App\Filament\Tenant\Resources\SupplierResource\RelationManagers\PurchasingsRelationManager;
use App\Models\Tenants\Supplier;
use App\Traits\HasTranslatableResource;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SupplierResource extends Resource
{
    use HasTranslatableResource;

    protected static ?string $model = Supplier::class;

    protected static ?string $navigationIcon = 'heroicon-o-queue-list';

    public static function form(Form $form): Form
    {
        return $form
            ->schema(Supplier::form());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ...Supplier::columns(),
                TextColumn::make('purchasings_count')
                    ->label(__('Purchasing amount'))
                    ->counts('purchasings'),
            ])
            ->filters([
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
                Tables\Actions\RestoreAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            PurchasingsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSuppliers::route('/'),
            'create' => Pages\CreateSupplier::route('/create'),
            'edit' => Pages\EditSupplier::route('/{record}/edit'),
        ];
    }
}
