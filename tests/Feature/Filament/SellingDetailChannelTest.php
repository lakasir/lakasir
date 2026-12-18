<?php

use App\Filament\Tenant\Resources\SellingResource\Pages\ViewSelling;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Selling;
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

function detailSelling(array $attributes = []): Selling
{
    return Selling::factory()->create(array_merge([
        'payment_method_id' => PaymentMethod::first()->getKey(),
        'money_changes' => 0,
        'total_qty' => 1,
        'total_price' => 50000,
        'total_discount_per_item' => 0,
        'discount_price' => 0,
        'tax' => 0,
        'tax_price' => 0,
    ], $attributes));
}

test('the selling detail shows the channel and the net received for a delivery order', function () {
    $selling = detailSelling(['channel' => 'grabfood', 'fee' => 10000]);

    Livewire::test(ViewSelling::class, ['record' => $selling->getRouteKey()])
        ->assertSee('GrabFood')
        ->assertSee('Platform fee')
        ->assertSee('Net received')
        ->assertSee('40,000');
});

test('the selling detail shows a direct sale without any fee row', function () {
    $selling = detailSelling();

    Livewire::test(ViewSelling::class, ['record' => $selling->getRouteKey()])
        ->assertSee('Direct sale')
        ->assertDontSee('Platform fee')
        ->assertDontSee('Net received');
});
