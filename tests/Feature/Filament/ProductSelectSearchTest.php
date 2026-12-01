<?php

use App\Filament\Tenant\Resources\PurchasingResource\Traits\HasPurchasingForm;
use App\Filament\Tenant\Resources\StockOpnameResource\Traits\HasStockOpnameItemForm;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    actingAs(User::first());
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
});

test('the product selects no longer search a barcode column on products', function () {
    $forms = [
        new class
        {
            use HasPurchasingForm;

            public function schema(): array
            {
                return $this->get();
            }
        },
        new class
        {
            use HasStockOpnameItemForm;

            public function schema(): array
            {
                return $this->get();
            }
        },
    ];

    foreach ($forms as $form) {
        expect($form->schema()[0]->getSearchColumns())->toBe(['name']);
    }
});
