<?php

namespace App\Filament\Tenant\Resources;

use App\Features\ProductInitialPrice;
use App\Features\ProductSku;
use App\Features\ProductStock;
use App\Features\ProductType;
use App\Filament\Tenant\Resources\ProductResource\Pages;
use App\Filament\Tenant\Resources\ProductResource\Traits\HasProductForm;
use App\Filament\Tenant\Resources\ProductResource\Traits\TogglesProductState;
use App\Filament\Tenant\Resources\Traits\HasUploadFileField;
use App\Models\Tenants\Product;
use App\Models\Tenants\Setting;
use App\Services\Tenants\InitialPriceLock;
use App\Traits\HasTranslatableResource;
use Filament\Forms\Components\Grid;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Support\Enums\ActionSize;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Laravel\Pennant\Feature;

class ProductResource extends Resource
{
    use HasProductForm, HasTranslatableResource, HasUploadFileField;
    use TogglesProductState;

    protected static ?string $model = Product::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationIcon = 'heroicon-o-archive-box';

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'sku'];
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return [
            __('Name') => $record->name,
            __('Sku') => $record->sku,
            __('Stock') => $record->stock,
        ];
    }

    public static function getGlobalSearchResultUrl(Model $record): string
    {
        return ProductResource::getUrl('view', ['record' => $record]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (): Builder => Product::query()->with('stocks', 'category')->latest())
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('id')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('category.name')
                    ->toggleable()
                    ->translateLabel()
                    ->searchable(),
                TextColumn::make('name')
                    ->translateLabel()
                    ->searchable(['sku', 'name']),
                TextColumn::make('sku')
                    ->searchable()
                    ->toggleable()
                    ->visible(Feature::active(ProductSku::class)),
                TextColumn::make('primaryBarcode.code')
                    ->label(__('Barcode'))
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->searchable()
                    ->translateLabel(),
                TextColumn::make('stocks_sum_stock')
                    ->sum('stocks', 'stock')
                    ->label('stocks')
                    ->toggleable()
                    ->translateLabel()
                    ->visible(Feature::active(ProductStock::class))
                    ->sortable(),
                TextColumn::make('unit')
                    ->toggleable()
                    ->translateLabel(),
                TextColumn::make('initial_price')
                    ->visible(fn (): bool => feature(ProductInitialPrice::class) && ! InitialPriceLock::locked())
                    ->translateLabel()
                    ->sortable()
                    ->money(Setting::get('currency', 'IDR')),
                TextColumn::make('selling_price')
                    ->translateLabel()
                    ->sortable()
                    ->money(Setting::get('currency', 'IDR')),
                TextColumn::make('net_profit')
                    ->visible(fn (): bool => feature(ProductInitialPrice::class) && ! InitialPriceLock::locked())
                    ->translateLabel()
                    ->sortable()
                    ->money(Setting::get('currency', 'IDR')),
                TextColumn::make('type')
                    ->visible(Feature::active(ProductType::class))
                    ->translateLabel(),
                TextColumn::make('show')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state) => $state ? __('Active') : __('Inactive'))
                    ->icon(fn (bool $state) => $state ? 'heroicon-s-check-circle' : 'heroicon-s-x-circle')
                    ->color(fn (bool $state) => $state ? 'success' : 'danger')
                    ->sortable(),
                TextColumn::make('is_non_stock')
                    ->label(__('Non stock'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state) => $state ? __('Yes') : __('No'))
                    ->icon(fn (bool $state) => $state ? 'heroicon-s-archive-box-x-mark' : 'heroicon-s-archive-box')
                    ->color(fn (bool $state) => $state ? 'warning' : 'gray')
                    ->toggleable()
                    ->visible(Feature::active(ProductStock::class))
                    ->sortable(),
            ])
            ->searchPlaceholder(__('Search (SKU, name, barcode)'))
            ->filters([
                Filter::make('expired')
                    ->toggle()
                    ->query(function (Builder $query) {
                        return $query
                            ->nearestExpiredProduct()
                            ->reorder();
                    }),
                SelectFilter::make('show')
                    ->label(__('Status'))
                    ->options([
                        0 => __('Inactive'),
                        1 => __('Active'),
                    ]),
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\ViewAction::make(),
                    Tables\Actions\EditAction::make(),
                    Tables\Actions\Action::make('print-label')
                        ->label(__('Print Label'))
                        ->icon('heroicon-o-printer')
                        ->url(fn (Product $record) => static::getUrl('print-label', ['record' => $record])),
                    Tables\Actions\Action::make('toggle-show')
                        ->label(fn (Product $record) => $record->show ? __('Inactivate') : __('Activate'))
                        ->icon(fn (Product $record) => $record->show ? 'heroicon-s-x-circle' : 'heroicon-s-rocket-launch')
                        ->authorize(fn (Product $record): bool => static::canEdit($record))
                        ->action(fn (Product $record) => static::toggleProductVisibility($record)),
                    Tables\Actions\Action::make('toggle-non-stock')
                        ->label(fn (Product $record) => $record->is_non_stock ? __('Mark as stock') : __('Mark as non stock'))
                        ->icon(fn (Product $record) => $record->is_non_stock ? 'heroicon-s-archive-box' : 'heroicon-s-archive-box-x-mark')
                        ->visible(Feature::active(ProductStock::class))
                        ->authorize(fn (Product $record): bool => static::canEdit($record))
                        ->action(fn (Product $record) => static::toggleProductNonStock($record)),
                    Tables\Actions\DeleteAction::make(),
                    Tables\Actions\RestoreAction::make(),
                    Tables\Actions\ForceDeleteAction::make(),
                ])
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->size(ActionSize::Small)
                    ->button()
                    ->translateLabel(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    private function generateForm(): array
    {
        return [
            Grid::make()
                ->columns(3)
                ->schema([
                    Grid::make()
                        ->columns(1)
                        ->schema([
                            $this->generateFileUploadFormComponent()
                                ->getUploadedFileUsing(function (string $file, string|array|null $storedFileNames) {
                                    return $this->getUploadedFileUsing($this->generateFileUploadFormComponent(), $file, $storedFileNames);
                                }),
                        ]),
                ]),
            $this->generateNameFormComponent()
                ->columnSpanFull(),
            $this->generateBarcodeFormComponent()
                ->columnSpanFull(),
            $this->generateSkuFormComponent(),
            $this->generateCategoryFormComponent(),
            $this->generateStockFormComponent(),
            $this->generateUnitFormComponent(),
            $this->generateExpiredFormComponent(),
            $this->generateInitialPriceFormComponent(),
            $this->generateSellingPriceFormComponent(),
            $this->generateTypeFormComponent()
                ->columnSpan(1),
            $this->generateNonStockFormComponent(),
        ];
    }

    public static function form(Form $form): Form
    {
        return $form->schema((new self)->generateForm());
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\ImageEntry::make('hero_images'),
            TextEntry::make('name')
                ->translateLabel(),
            TextEntry::make('category.name')
                ->translateLabel(),
            TextEntry::make('sku')
                ->translateLabel(),
            TextEntry::make('primaryBarcode.code')
                ->label(__('Barcodes'))
                ->translateLabel(),
            //            Infolists\Components\TextEntry::make('stocks_sum_stock')
            //                                    ->sum('stocks', 'stock')
            //                                    ->label("stocks")
            //                ->icon(fn (int $state) => $state <= Setting::get('minimum_stock_nofication', 0) ? 'heroicon-s-exclamation-triangle' : '')
            //                ->iconColor(Color::Yellow)
            //                ->translateLabel(),
            TextEntry::make('is_non_stock')
                ->badge()
                ->formatStateUsing(fn (bool $state) => $state ? __('Yes') : __('No'))
                ->icon(fn (bool $state) => $state ? 'heroicon-s-archive-box-x-mark' : 'heroicon-s-archive-box')
                ->color(fn (bool $state) => $state ? 'warning' : 'gray')
                ->translateLabel(),
            TextEntry::make('unit')
                ->translateLabel(),
            TextEntry::make('initial_price')
                ->hidden(fn (): bool => InitialPriceLock::locked())
                ->money(Setting::get('currency', 'IDR'))
                ->size(TextEntry\TextEntrySize::Large)
                ->translateLabel(),
            TextEntry::make('selling_price')
                ->money(Setting::get('currency', 'IDR'))
                ->size(TextEntry\TextEntrySize::Large)
                ->translateLabel(),
        ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'view' => Pages\ViewProduct::route('/{record}'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
            'print-label' => Pages\PrintLabel::route('/{record}/print-label'),
        ];
    }
}
