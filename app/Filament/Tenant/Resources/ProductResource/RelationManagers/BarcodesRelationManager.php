<?php

namespace App\Filament\Tenant\Resources\ProductResource\RelationManagers;

use App\Rules\UniqueBarcode;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class BarcodesRelationManager extends RelationManager
{
    protected static string $relationship = 'barcodes';

    public function form(Form $form): Form
    {
        return $form
            ->columns(3)
            ->schema(static::schema());
    }

    /**
     * Shared by the relation manager and the "Add barcode" header shortcut on
     * the product view, so both ask for the same fields.
     *
     * @return array<int, Forms\Components\Component>
     */
    public static function schema(): array
    {
        return [
            Forms\Components\TextInput::make('code')
                ->label(__('Barcode'))
                ->required()
                ->rules(fn (Get $get) => [new UniqueBarcode($get('id'))])
                ->helperText(__('Point the cursor to this input first then scan the barcode'))
                ->suffixAction(
                    Forms\Components\Actions\Action::make('scan')
                        ->icon('heroicon-o-camera')
                        ->label(__('Scan'))
                        ->modalHeading(__('Scan a barcode'))
                        ->modalContent(fn (Forms\Components\Actions\Action $action) => view('filament.components.barcode-scanner', [
                            'statePath' => $action->getComponent()->getStatePath(),
                        ]))
                        ->modalWidth('lg')
                        ->closeModalByClickingAway(false)
                        ->modalCloseButton(false)
                        ->modalSubmitAction(false)
                        ->modalCancelAction(
                            fn (Forms\Components\Actions\Action $action) => $action->label(__('Cancel'))
                                ->extraAttributes([
                                    'id' => 'close-barcode-scanner-button',
                                ])
                        )
                )
                ->columnSpan(2),
            Forms\Components\Select::make('type')
                ->label(__('Type'))
                ->options([
                    'primary' => __('Primary'),
                    'secondary' => __('Secondary'),
                    'internal' => __('Intern'),
                    'supplier' => __('Suplier'),
                    'other' => __('Other'),
                ])
                ->default('primary')
                ->required(),
            Forms\Components\TextInput::make('description')
                ->label(__('Description'))
                ->placeholder(__('Optional barcode description'))
                ->columnSpan(2),
            Forms\Components\Toggle::make('is_active')
                ->label(__('Active'))
                ->default(true)
                ->helperText(__('An inactive barcode is not found by the POS scanner.')),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('code')
            ->columns([
                Tables\Columns\TextColumn::make('code')
                    ->label(__('Barcode'))
                    ->searchable()
                    ->copyable(),
                Tables\Columns\TextColumn::make('type')
                    ->label(__('Type'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'primary' => __('Primary'),
                        'secondary' => __('Secondary'),
                        'internal' => __('Intern'),
                        'supplier' => __('Suplier'),
                        default => __('Other'),
                    }),
                Tables\Columns\TextColumn::make('description')
                    ->label(__('Description'))
                    ->placeholder('-'),
                Tables\Columns\IconColumn::make('is_active')
                    ->label(__('Active'))
                    ->boolean(),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()
                    ->label(__('Add barcode')),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Barcodes');
    }

    public function isReadOnly(): bool
    {
        return true;
    }
}
