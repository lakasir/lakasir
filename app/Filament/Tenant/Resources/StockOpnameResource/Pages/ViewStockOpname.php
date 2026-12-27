<?php

namespace App\Filament\Tenant\Resources\StockOpnameResource\Pages;

use App\Constants\StockOpnameStatus;
use App\Filament\Tenant\Resources\StockOpnameResource;
use App\Filament\Tenant\Resources\StockOpnameResource\RelationManagers\StockOpnameItemsRelationManager;
use App\Filament\Tenant\Resources\Traits\HasItemData;
use App\Filament\Tenant\Resources\Traits\RedirectToIndex;
use App\Filament\Tenant\Resources\Traits\RefreshThePage;
use App\Models\Tenants\Product;
use App\Models\Tenants\StockOpname;
use App\Services\Tenants\StockOpnameItemService;
use App\Services\Tenants\StockOpnameService;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\ActionSize;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ViewStockOpname extends ViewRecord
{
    use HasItemData, RedirectToIndex, RefreshThePage;

    protected static string $resource = StockOpnameResource::class;

    protected static string $view = 'filament.tenant.resources.stock-opname.pages.view-record';

    private StockOpnameService $sOService;

    public function __construct()
    {
        $this->sOService = new StockOpnameService;
    }

    protected function loads(): array
    {
        return [
            'stockOpnameItems',
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('update_status')
                ->form([
                    Select::make('status')
                        ->required()
                        ->default($this->record->status)
                        ->options($this->statusOptions()),
                ])
                ->action(function ($data, StockOpname $so, StockOpnameService $stockOpnameService) {
                    Gate::authorize('changeStatus', [$so, $data['status']]);

                    try {
                        $stockOpnameService->updateStatus($so, $data['status']);
                    } catch (ValidationException $exception) {
                        Notification::make()
                            ->title($exception->getMessage())
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make('success')
                        ->title(__('Status updated'))
                        ->success()
                        ->send();
                    $this->refreshPage();
                })
                ->icon('heroicon-s-pencil-square')
                ->visible(fn (): bool => $this->statusOptions() !== []),
            Actions\ActionGroup::make([
                Actions\DeleteAction::make()
                    ->visible(function (StockOpname $so) {
                        return $so->status != StockOpnameStatus::approved;
                    })
                    ->action(function (StockOpname $sO) {
                        if ($this->record->user_id != auth()->id()) {
                            Notification::make()
                                ->title(__('PIC should be same with logged user'))
                                ->warning()
                                ->send();

                            return;
                        }
                        $this->sOService->delete($sO);
                        $this->redirect(static::getResource()::getUrl('index'));
                    }),
                Actions\EditAction::make()
                    ->visible(function (StockOpname $so) {
                        return $so->status != StockOpnameStatus::approved;
                    }),

            ])
                ->label(__('More actions'))
                ->icon('heroicon-m-ellipsis-vertical')
                ->size(ActionSize::Small)
                ->color('gray')
                ->visible(function (StockOpname $so) {
                    return $so->status != StockOpnameStatus::approved;
                })
                ->button(),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function statusOptions(): array
    {
        return Arr::where(
            StockOpnameStatus::all()->toArray(),
            fn (string $label, string $status): bool => Gate::allows('changeStatus', [$this->getRecord(), $status]),
        );
    }

    public function getTitle(): string|Htmlable
    {
        return '#'.$this->getRecord()->number;
    }

    public function getRelationManagers(): array
    {
        return [
            StockOpnameItemsRelationManager::make(),
        ];
    }

    public function storeProductUsingBarcode(string $barcode): void
    {
        Gate::authorize('update', $this->getRecord());

        if ($this->getRecord()->status == StockOpnameStatus::approved) {
            Notification::make()
                ->title(__('This stock opname has been approved'))
                ->warning()
                ->send();

            return;
        }
        /** @var StockOpname $stockOpname */
        $stockOpname = $this->getRecord();
        if ($stockOpname->user_id != auth()->id()) {
            Notification::make()
                ->title(__('PIC should be same with logged user'))
                ->warning()
                ->send();

            return;
        }

        /** @var Product $product */
        $product = Product::findByBarcodeOrSku($barcode);
        if (! $product) {
            Notification::make()
                ->title(__('Product not found'))
                ->warning()
                ->send();

            return;
        }
        $counted = $stockOpname->stockOpnameItems()->where('product_id', $product->id)->value('actual_stock') ?? 0;

        (new StockOpnameItemService)->record($stockOpname, [
            'product_id' => $product->id,
            'actual_stock' => $counted + 1,
            'adjustment_type' => 'manual_input',
        ]);

        $this->refreshPage();
    }
}
