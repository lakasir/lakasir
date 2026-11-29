<?php

use App\Filament\Tenant\Pages\Printer;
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

test('the browser print dialog driver saves without picking a printer', function () {
    Livewire::test(Printer::class)
        ->set('data.name', 'Kasir depan')
        ->set('data.driver', 'browser')
        ->set('data.paperWidth', '80mm')
        ->call('validateInput')
        ->assertHasNoErrors()
        ->assertDontSee(__('Please click the select printer button to choose the connected printer'));
});

test('a USB or Bluetooth driver still needs a printer', function (string $driver) {
    Livewire::test(Printer::class)
        ->set('data.name', 'Kasir depan')
        ->set('data.driver', $driver)
        ->call('validateInput')
        ->assertHasErrors(['data.printer' => 'required'])
        ->assertSee(__('Please click the select printer button to choose the connected printer'));
})->with(['usb', 'bluetooth']);

test('paper width defaults to 58 mm', function () {
    Livewire::test(Printer::class)->assertSet('data.paperWidth', '58mm');
});
