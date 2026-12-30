<?php

namespace App\Filament\Tenant\Resources\StockOpnameResource\RelationManagers;

use App\Constants\StockOpnameStatus;
use App\Filament\Tenant\Resources\StockOpnameResource;
use App\Filament\Tenant\Resources\StockOpnameResource\Traits\HasStockOpnameItemForm;
use App\Filament\Tenant\Resources\Traits\RefreshThePage;
use App\Models\Tenants\StockOpnameItem;
use App\Services\Tenants\StockOpnameItemService;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class StockOpnameItemsRelationManager extends RelationManager
{
    use HasStockOpnameItemForm, RefreshThePage;

    protected static string $relationship = 'stockOpnameItems';

    private StockOpnameItemService $soIService;

    public function __construct()
    {
        $this->soIService = new StockOpnameItemService;
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema($this->get('product'));
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('product.name')
                    ->translateLabel(),
                Tables\Columns\SelectColumn::make('adjustment_type')
                    ->options([
                        'broken' => __('Broken'),
                        'lost' => __('Lost'),
                        'expired' => __('Expired'),
                        'manual_input' => __('Manual Input'),
                        'match' => __('Match'),
                    ])
                    ->translateLabel()
                    ->disabled(fn () => $this->isReadOnly()),
                Tables\Columns\TextColumn::make('current_stock')
                    ->translateLabel(),
                Tables\Columns\TextInputColumn::make('actual_stock')
                    ->type('number')
                    ->translateLabel()
                    ->disabled(fn () => $this->isReadOnly())
                    ->rules([
                        'required',
                        'numeric',
                        'min:0',
                    ])
                    ->updateStateUsing(function (StockOpnameItem $record, $state) {
                        $this->soIService->update($record, ['actual_stock' => $state]);

                        return $state;
                    }),
                Tables\Columns\TextColumn::make('missing_stock')
                    ->translateLabel(),
                Tables\Columns\ImageColumn::make('attachment')
                    ->translateLabel(),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()
                    ->using(fn (array $data): StockOpnameItem => $this->soIService->record($this->getOwnerRecord(), $data)),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->using(fn (StockOpnameItem $record, array $data) => $this->soIService->update($record, $data)),
                Tables\Actions\DeleteAction::make(),
            ]);
    }

    public function isReadOnly(): bool
    {
        $so = $this->getOwnerRecord();

        return $so->status == StockOpnameStatus::approved || ! StockOpnameResource::canEdit($so);
    }
}
