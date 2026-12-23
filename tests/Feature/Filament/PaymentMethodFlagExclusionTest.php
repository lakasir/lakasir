<?php

use App\Filament\Tenant\Resources\PaymentMethodResource\Pages\CreatePaymentMethod;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    actingAs(User::first());
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
});

test('picking qris clears the cash flag', function () {
    Livewire::test(CreatePaymentMethod::class)
        ->fillForm(['name' => 'QRIS', 'is_cash' => true])
        ->set('data.is_qris', true)
        ->assertFormSet(['is_cash' => false, 'is_qris' => true]);
});

test('picking cash clears the qris flag', function () {
    Livewire::test(CreatePaymentMethod::class)
        ->fillForm(['name' => 'Cash lagi', 'is_qris' => true])
        ->set('data.is_cash', true)
        ->assertFormSet(['is_qris' => false, 'is_cash' => true]);
});
