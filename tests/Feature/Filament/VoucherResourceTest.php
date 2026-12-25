<?php

use App\Features\Voucher as VoucherFeature;
use App\Filament\Tenant\Resources\VoucherResource\Pages\CreateVoucher;
use App\Models\Tenants\User;
use App\Models\Tenants\Voucher;
use Filament\Facades\Filament;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    actingAs(User::firstOrFail());
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
    Feature::activate(VoucherFeature::class);
});

function voucherFormData(array $overrides = []): array
{
    return array_merge([
        'name' => 'Promo Akhir Tahun',
        'code' => 'AKHIR'.uniqid(),
        'type' => 'percentage',
        'nominal' => 150,
        'kuota' => 10,
        'start_date' => today()->toDateString(),
        'expired' => today()->addWeek()->toDateString(),
        'minimal_buying' => 0,
    ], $overrides);
}

test('a percentage voucher above 100 is rejected', function () {
    Livewire::test(CreateVoucher::class)
        ->fillForm(voucherFormData())
        ->call('create')
        ->assertHasFormErrors(['nominal' => 'max']);

    expect(Voucher::count())->toBe(0);
});

test('a percentage voucher up to 100 and a flat voucher above 100 are accepted', function () {
    Livewire::test(CreateVoucher::class)
        ->fillForm(voucherFormData(['nominal' => 100]))
        ->call('create')
        ->assertHasNoFormErrors();

    Livewire::test(CreateVoucher::class)
        ->fillForm(voucherFormData([
            'type' => 'flat',
            'nominal' => 15000,
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Voucher::count())->toBe(2);
});
