<?php

namespace App\Filament\Tenant\Resources\PaymentMethodResource\Pages;

use App\Filament\Tenant\Resources\PaymentMethodResource;
use App\Models\Tenants\PaymentMethod;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditPaymentMethod extends EditRecord
{
    protected static string $resource = PaymentMethodResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->visible(fn (PaymentMethod $record): bool => $record->canBeDeleted()),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return '/member/payment-methods';
    }
}
