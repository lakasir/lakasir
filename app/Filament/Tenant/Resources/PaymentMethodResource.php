<?php

namespace App\Filament\Tenant\Resources;

use App\Constants\ImageUpload;
use App\Enums\SalesChannel;
use App\Filament\Tenant\Resources\PaymentMethodResource\Pages;
use App\Models\Tenants\PaymentMethod;
use App\Traits\HasTranslatableResource;
use Filament\Forms\Components\Card;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PaymentMethodResource extends Resource
{
    use HasTranslatableResource;

    protected static ?string $model = PaymentMethod::class;

    protected static ?string $navigationIcon = 'heroicon-o-credit-card';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                TextInput::make('name')
                    ->translateLabel()
                    ->columnSpanFull(),
                Select::make('channel')
                    ->label(__('Sales channel'))
                    ->options(fn (): array => collect(SalesChannel::cases())
                        ->filter(fn (SalesChannel $case): bool => $case->isDelivery())
                        ->mapWithKeys(fn (SalesChannel $case): array => [$case->value => $case->label()])
                        ->all())
                    ->placeholder(__('Every sale'))
                    ->helperText(__('A method with a channel is only offered on sales from that channel.'))
                    ->columnSpanFull(),
                Card::make([
                    Checkbox::make('is_cash')
                        ->inline()
                        ->live()
                        ->afterStateUpdated(function (?bool $state, Set $set): void {
                            if ($state) {
                                $set('is_qris', false);
                            }
                        }),
                    Checkbox::make('is_debit')->inline(),
                    Checkbox::make('is_credit')->inline(),
                    Checkbox::make('is_wallet')->inline(),
                    Checkbox::make('is_qris')
                        ->label('Is QRIS')
                        ->inline()
                        ->live()
                        ->afterStateUpdated(function (?bool $state, Set $set): void {
                            if ($state) {
                                $set('is_cash', false);
                            }
                        }),
                ]),
                FileUpload::make('qris_image')
                    ->label(__('QRIS image'))
                    ->helperText(__('The static merchant QRIS code shown to the customer in the POS app.'))
                    ->disk(config('filesystems.upload_disk'))
                    ->directory('qris')
                    ->image()
                    ->acceptedFileTypes(ImageUpload::ACCEPTED_MIME_TYPES)
                    ->visible(fn (Get $get): bool => (bool) $get('is_qris'))
                    ->required(fn (Get $get): bool => (bool) $get('is_qris'))
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        $moreThanOneMethod = PaymentMethod::count() > 1;

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount([
                'paidSellings as paid_sellings_count',
                'paidPurchasings as paid_purchasings_count',
                'receivablePayments as receivable_payments_count',
            ]))
            ->checkIfRecordIsSelectableUsing(fn (PaymentMethod $record): bool => $record->canBeDeleted($moreThanOneMethod))
            ->columns([
                TextColumn::make('name')
                    ->translateLabel()
                    ->searchable(),
                TextColumn::make('channel')
                    ->label(__('Sales channel'))
                    ->badge()
                    ->getStateUsing(fn (PaymentMethod $record): string => $record->channel?->label() ?? __('Every sale'))
                    ->color(fn (string $state): string => $state === __('Every sale') ? 'gray' : 'info'),
                TextColumn::make('transaction_usage')
                    ->label(__('Used in transactions'))
                    ->badge()
                    ->getStateUsing(fn (PaymentMethod $record): int => $record->transactionUsageCount())
                    ->color(fn (int $state): string => $state > 0 ? 'warning' : 'gray'),
                TextColumn::make('is_cash')
                    ->badge()
                    ->icon(fn (string $state): string => $state === 'Yes' ? 'heroicon-s-banknotes' : 'heroicon-s-x-circle')
                    ->getStateUsing(function (PaymentMethod $pMethod) {
                        return $pMethod->is_cash ? 'Yes' : 'No';
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'No' => 'danger',
                        'Yes' => 'success',
                    }),
                TextColumn::make('is_debit')
                    ->badge()
                    ->icon(fn (string $state): string => $state === 'Yes' ? 'heroicon-s-credit-card' : 'heroicon-s-x-circle')
                    ->getStateUsing(function (PaymentMethod $pMethod) {
                        return $pMethod->is_debit ? 'Yes' : 'No';
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'No' => 'danger',
                        'Yes' => 'success',
                    }),
                TextColumn::make('is_credit')
                    ->badge()
                    ->icon(fn (string $state): string => $state === 'Yes' ? 'heroicon-s-credit-card' : 'heroicon-s-x-circle')
                    ->getStateUsing(function (PaymentMethod $pMethod) {
                        return $pMethod->is_credit ? 'Yes' : 'No';
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'No' => 'danger',
                        'Yes' => 'success',
                    }),
                TextColumn::make('is_wallet')
                    ->badge()
                    ->icon(fn (string $state): string => $state === 'Yes' ? 'heroicon-s-wallet' : 'heroicon-s-x-circle')
                    ->getStateUsing(function (PaymentMethod $pMethod) {
                        return $pMethod->is_wallet ? 'Yes' : 'No';
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'No' => 'danger',
                        'Yes' => 'success',
                    }),
                TextColumn::make('is_qris')
                    ->label('Is QRIS')
                    ->badge()
                    ->icon(fn (string $state): string => $state === 'Yes' ? 'heroicon-s-qr-code' : 'heroicon-s-x-circle')
                    ->getStateUsing(function (PaymentMethod $pMethod) {
                        return $pMethod->is_qris ? 'Yes' : 'No';
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'No' => 'danger',
                        'Yes' => 'success',
                    }),
            ])
            ->filters([
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (PaymentMethod $record): bool => $record->canBeDeleted($moreThanOneMethod)),
                Tables\Actions\RestoreAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()
                        ->visible(fn (): bool => $moreThanOneMethod
                            && PaymentMethod::query()
                                ->whereDoesntHave('paidSellings')
                                ->whereDoesntHave('paidPurchasings')
                                ->whereDoesntHave('receivablePayments')
                                ->exists()),
                ]),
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
            'index' => Pages\ListPaymentMethods::route('/'),
            'create' => Pages\CreatePaymentMethod::route('/create'),
            'edit' => Pages\EditPaymentMethod::route('/{record}/edit'),
        ];
    }
}
