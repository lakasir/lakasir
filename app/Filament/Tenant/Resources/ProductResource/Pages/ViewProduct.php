<?php

namespace App\Filament\Tenant\Resources\ProductResource\Pages;

use App\Features\PrintProductLabel;
use App\Features\ProductBarcode;
use App\Features\ProductStock;
use App\Filament\Tenant\Resources\ProductResource;
use App\Filament\Tenant\Resources\ProductResource\RelationManagers\BarcodesRelationManager;
use App\Filament\Tenant\Resources\ProductResource\RelationManagers\PriceUnitsRelationManager;
use App\Filament\Tenant\Resources\ProductResource\RelationManagers\SellingDetailsRelationManager;
use App\Filament\Tenant\Resources\ProductResource\RelationManagers\StocksRelationManager;
use App\Filament\Tenant\Resources\ProductResource\Traits\TogglesProductState;
use App\Filament\Tenant\Resources\ProductResource\Widgets\StatsProduct;
use App\Filament\Tenant\Resources\Traits\RefreshThePage;
use App\Models\Tenants\Product;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\ActionSize;
use Illuminate\Support\Facades\Gate;
use Laravel\Pennant\Feature;

class ViewProduct extends ViewRecord
{
    use RefreshThePage;
    use TogglesProductState;

    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make(__($this->record->show ? 'Status active' : 'Status inactive'))
                ->badge()
                ->badgeColor(Color::Red),
            Action::make('addBarcode')
                ->label(__('Add barcode'))
                ->icon('heroicon-s-qr-code')
                ->color('gray')
                ->visible(can('update product') && feature(ProductBarcode::class))
                ->form(BarcodesRelationManager::schema())
                ->action(fn (array $data) => $this->addBarcode($data)),
            ActionGroup::make([
                Actions\EditAction::make(),
                Action::make(__('Print Label'))
                    ->icon('heroicon-s-printer')
                    ->visible(can('can print label') && feature(PrintProductLabel::class))
                    ->action(fn ($data) => $this->printLabel($data)),
                Action::make($this->record->show ? __('Inactivate') : __('Activate'))
                    ->icon($this->record->show ? 'heroicon-s-x-circle' : 'heroicon-s-rocket-launch')
                    ->authorize(fn (): bool => static::getResource()::canEdit($this->record))
                    ->action('toggleShow'),
                Actions\DeleteAction::make(),
            ])
                ->label(__('More actions'))
                ->icon('heroicon-m-ellipsis-vertical')
                ->size(ActionSize::Small)
                ->color('gray')
                ->button(),
        ];
    }

    /**
     * The header shortcut for a barcode the relation manager below already
     * lists; it saves the trip into that table's own Create action.
     *
     * @param  array<string, mixed>  $data
     */
    public function addBarcode(array $data): void
    {
        Gate::authorize('update', $this->record);

        /** @var Product $product */
        $product = $this->record;
        $product->barcodes()->create($data);

        Notification::make()
            ->title(__('Barcode added'))
            ->success()
            ->send();

        $this->refreshPage();
    }

    public function printLabel(): void
    {
        $this->redirect($this->getResource()::getUrl('print-label', [
            'record' => $this->record,
        ]));
    }

    public function toggleShow(): void
    {
        Gate::authorize('update', $this->record);

        static::toggleProductVisibility($this->record);

        $this->refreshPage();
    }

    protected function getHeaderWidgets(): array
    {
        return [
            StatsProduct::make(['product' => $this->record]),
        ];
    }

    public function getRelationManagers(): array
    {
        $relations = [
            SellingDetailsRelationManager::make(),
            PriceUnitsRelationManager::make(),
        ];

        if (Feature::active(ProductBarcode::class)) {
            array_unshift($relations, BarcodesRelationManager::make());
        }

        if (! $this->record->is_non_stock && Feature::active(ProductStock::class)) {
            return [
                StocksRelationManager::make(),
                ...$relations,
            ];
        }

        return $relations;
    }
}
