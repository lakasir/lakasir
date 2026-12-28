<?php

namespace App\Filament\Tenant\Resources\PurchasingResource\RelationManagers;

use App\Constants\PurchasingStatus;
use App\Events\RecalculateEvent;
use App\Filament\Tenant\Resources\PurchasingResource;
use App\Filament\Tenant\Resources\PurchasingResource\Traits\HasPurchasingForm;
use App\Filament\Tenant\Resources\Traits\RefreshThePage;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Stock;
use App\Services\Tenants\InitialPriceLock;
use App\Services\Tenants\PurchasingService;
use App\Services\Tenants\StockService;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Table;
use Illuminate\Support\Number;

class StocksRelationManager extends RelationManager
{
    use HasPurchasingForm, RefreshThePage;

    protected static string $relationship = 'stocks';

    private StockService $stockService;

    private PurchasingService $purchasingService;

    public function __construct()
    {
        $this->stockService = new StockService;
        $this->purchasingService = new PurchasingService;
    }

    public function form(Form $form): Form
    {
        return $form->schema($this->get('product'))
            ->columns(1);
    }

    public function table(Table $table): Table
    {
        $disabled = $this->isReadOnly();

        return $table
            ->recordTitleAttribute('product.name')
            ->description(fn (): ?string => ! $this->isReadOnly() && InitialPriceLock::locked()
                ? __('Show the initial price with the lock button at the top to add or edit items.')
                : null)
            ->contentFooter(function () {
                return view('filament.tenant.resources.purchasings.table.footer', [
                    'total_selling_price' => Number::format($this->ownerRecord->total_selling_price),
                    'total_initial_price' => InitialPriceLock::locked() ? null : Number::format($this->ownerRecord->total_initial_price),
                ]);
            })
            ->paginated(false)
            ->columns([
                TextColumn::make('product.name')
                    ->translateLabel(),
                TextInputColumn::make('init_stock')
                    ->type('number')
                    ->translateLabel()
                    ->disabled($disabled)
                    ->rules([
                        'required',
                        'numeric',
                        'min:0',
                    ])
                    ->updateStateUsing(function (Stock $record, $state) {
                        $this->stockService->update($record, ['stock' => $state], shownStock: (float) $record->init_stock);
                        $this->purchasingService->update(
                            $this->ownerRecord->getKey(),
                            $this->purchasingService->getUpdatedPrice($this->ownerRecord)
                        );
                        if ($record->is_ready) {
                            RecalculateEvent::dispatch(collect([$record->product]), []);
                        }
                        $this->refreshPage();

                        return $state;
                    }),
                TextInputColumn::make('expired')
                    ->disabled($disabled)
                    ->type('date')
                    ->translateLabel(),
                TextInputColumn::make('initial_price')
                    ->hidden(fn (): bool => InitialPriceLock::locked())
                    ->disabled($disabled)
                    ->type('number')
                    ->translateLabel(),
                TextInputColumn::make('selling_price')
                    ->disabled($disabled)
                    ->type('number')
                    ->translateLabel(),
                TextInputColumn::make('selling_price')
                    ->disabled($disabled)
                    ->type('number')
                    ->translateLabel(),
                TextColumn::make('total_initial_price')
                    ->hidden(fn (): bool => InitialPriceLock::locked())
                    ->translateLabel()
                    ->formatStateUsing(fn ($state) => Number::format($state)),
                TextColumn::make('total_selling_price')
                    ->translateLabel()
                    ->formatStateUsing(fn ($state) => Number::format($state)),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()
                    ->label(__('Add Item'))
                    ->hidden(fn (): bool => InitialPriceLock::locked())
                    ->action(function (array $data) {
                        /** @var Purchasing $purchasing */
                        $purchasing = $this->ownerRecord;
                        $stock = $this->stockService->create($data, $purchasing);
                        $this->purchasingService->update(
                            $purchasing->getKey(),
                            $this->purchasingService->getUpdatedPrice($purchasing)
                        );
                        if ($stock->is_ready) {
                            RecalculateEvent::dispatch(collect([$stock->product]), []);
                        }
                        $this->refreshPage();
                    }),
            ])
            ->actions([
                Tables\Actions\DeleteAction::make()
                    ->hiddenLabel()
                    ->icon('heroicon-s-x-mark')
                    ->visible(fn (Purchasing $purchasing) => $purchasing->status != PurchasingStatus::approved)
                    ->action(function (Stock $stock) {
                        $wasReady = $stock->is_ready;
                        $product = $stock->product;
                        $stock->delete();
                        $purchasing = $this->ownerRecord;
                        $this->purchasingService->update(
                            $purchasing->getKey(),
                            $this->purchasingService->getUpdatedPrice($purchasing)
                        );
                        if ($wasReady) {
                            RecalculateEvent::dispatch(collect([$product]), []);
                        }
                        $this->refreshPage();
                    }),
            ]);

    }

    public function isReadOnly(): bool
    {
        $purchasing = $this->getOwnerRecord();

        return $purchasing->status == PurchasingStatus::approved || ! PurchasingResource::canEdit($purchasing);
    }
}
