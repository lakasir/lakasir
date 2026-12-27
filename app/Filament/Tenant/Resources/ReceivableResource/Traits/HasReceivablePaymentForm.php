<?php

namespace App\Filament\Tenant\Resources\ReceivableResource\Traits;

use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Receivable;
use App\Models\Tenants\ReceivablePayment;
use App\Models\Tenants\Setting;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\RawJs;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

trait HasReceivablePaymentForm
{
    /**
     * Another cashier may have stored a payment since the form was opened.
     */
    private function storePayment(Closure $store): void
    {
        try {
            $store();
        } catch (ValidationException $e) {
            Notification::make()
                ->title($e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function getFormPayment(Receivable $receivable): array
    {
        return [
            Select::make('payment_method_id')
                ->label(__('Payment method'))
                ->options(PaymentMethod::query()->where('is_credit', 'false')->pluck('name', 'id'))
                ->required(),
            TextInput::make('amount')
                ->translateLabel()
                ->mask(RawJs::make('$money($input)'))
                ->stripCharacters(',')
                ->prefix(Setting::get('currency', 'IDR'))
                ->numeric()
                ->rule('gt:0')
                ->maxValue(fn (?Model $record): float => $receivable->rest_receivable
                    + ($record instanceof ReceivablePayment ? $record->amount : 0))
                ->required(),
            DatePicker::make('date')
                ->translateLabel()
                ->closeOnDateSelection()
                ->native(false)
                ->required(),
        ];
    }
}
