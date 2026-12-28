<?php

namespace App\Filament\Tenant\Resources\ProductResource\RelationManagers;

use App\Constants\StockType;
use App\Events\RecalculateEvent;
use App\Features\ProductExpired;
use App\Filament\Tenant\Resources\ProductResource\Traits\HasProductForm;
use App\Models\Tenants\Setting;
use App\Models\Tenants\Stock;
use App\Services\Tenants\InitialPriceLock;
use App\Services\Tenants\StockService;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StocksRelationManager extends RelationManager
{
    use HasProductForm;

    protected static string $relationship = 'stocks';

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Select::make('type')
                    ->required()
                    ->default(StockType::in)
                    ->options(fn (?Stock $record): array => StockType::choices($record?->type))
                    ->in(fn (?Stock $record): array => array_keys(StockType::choices($record?->type))),
                ...Stock::form(),
                Hidden::make('shown_stock')
                    ->visibleOn('edit'),
            ])
            ->columns(1);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('stock')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('purchasing'))
            ->description(fn (): ?string => InitialPriceLock::locked()
                ? __('Show the initial price with the lock button at the top to add or edit items.')
                : null)
            ->columns([
                Tables\Columns\TextColumn::make('stock'),
                Tables\Columns\TextColumn::make('init_stock'),
                Tables\Columns\TextColumn::make('date')
                    ->translateLabel(),
                Tables\Columns\TextColumn::make('expired')
                    ->visible(feature(ProductExpired::class))
                    ->translateLabel(),
                Tables\Columns\TextColumn::make('initial_price')
                    ->hidden(fn (): bool => InitialPriceLock::locked())
                    ->translateLabel()
                    ->money(Setting::get('currency', 'IDR')),
                Tables\Columns\TextColumn::make('selling_price')
                    ->translateLabel()
                    ->money(Setting::get('currency', 'IDR')),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()
                    ->action(function (array $data, StockService $stockService) {
                        $stockService->create(array_merge($data, [
                            'product_id' => $this->ownerRecord->id,
                            'is_ready' => true,
                        ]));

                        RecalculateEvent::dispatch(collect([$this->ownerRecord]), []);
                    })
                    ->createAnother(false),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->mutateRecordDataUsing(fn (array $data): array => array_merge($data, [
                        'shown_stock' => $data['stock'],
                    ]))
                    ->action(function (Stock $record, array $data, StockService $stockService) {
                        try {
                            DB::transaction(function () use ($record, $data, $stockService): void {
                                $stockService->update(
                                    $record,
                                    Arr::except($data, 'shown_stock'),
                                    shownStock: (float) $data['shown_stock'],
                                );
                                RecalculateEvent::dispatch(collect([$record->product]), []);
                            });
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->title($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                Tables\Actions\DeleteAction::make()
                    ->action(function (Stock $record) {
                        $product = $record->product;
                        $record->delete();
                        RecalculateEvent::dispatch(collect([$product]), []);
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()
                        ->action(function (Collection $records): void {
                            $records->reject(fn (Stock $record): bool => $record->isFromApprovedPurchasing())->each->delete();
                            RecalculateEvent::dispatch(collect([$this->ownerRecord]), []);
                        }),
                ]),
            ])
            ->checkIfRecordIsSelectableUsing(fn (Stock $record): bool => ! $record->isFromApprovedPurchasing());
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Stock History');
    }

    /**
     * The same permissions as the stock API. They live here and not in a policy
     * for Stock, because purchasing items are stocks too and follow the
     * purchasing permissions.
     */
    protected function canCreate(): bool
    {
        return can('create product stock') && ! InitialPriceLock::locked();
    }

    protected function canEdit(Model $record): bool
    {
        /** @var Stock $record */
        return can('update product stock') && ! InitialPriceLock::locked() && ! $record->isFromApprovedPurchasing();
    }

    protected function canDelete(Model $record): bool
    {
        /** @var Stock $record */
        return can('delete product stock') && ! $record->isFromApprovedPurchasing();
    }

    protected function canDeleteAny(): bool
    {
        return can('delete product stock');
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
