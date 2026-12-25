<?php

use App\Features\Voucher as VoucherFeature;
use App\Livewire\App\Vouchers\Form;
use App\Livewire\App\Vouchers\Index;
use App\Livewire\App\Vouchers\Show;
use App\Models\Company;
use App\Models\Tenants\Voucher;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';
require_once __DIR__.'/../Sales/helpers.php';

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Feature::activate(VoucherFeature::class);
});

function adminLaneVoucher(array $attributes = []): Voucher
{
    return Voucher::create($attributes + [
        'name' => 'Diskon',
        'code' => 'DISC10',
        'type' => 'percentage',
        'nominal' => 10,
        'kuota' => 5,
        'start_date' => now()->subDay()->toDateString(),
        'expired' => now()->addWeek()->toDateString(),
        'minimal_buying' => 10000,
    ]);
}

test('the voucher list renders, searches and filters expired', function () {
    actingAs(adminLaneOwner());
    adminLaneVoucher([
        'name' => 'Promo Natal',
        'code' => 'XMAS',
    ]);
    adminLaneVoucher([
        'name' => 'Promo Lama',
        'code' => 'OLD',
        'start_date' => '2025-01-01',
        'expired' => '2025-02-01',
    ]);

    get(route('app.vouchers.index'))->assertOk()->assertSee('Promo Natal')->assertSee('Promo Lama');

    Livewire::test(Index::class)
        ->set('filters.status', 'expired')
        ->assertSee('Promo Lama')
        ->assertDontSee('Promo Natal')
        ->set('filters.status', 'active')
        ->assertSee('Promo Natal')
        ->assertDontSee('Promo Lama')
        ->set('filters.status', null)
        ->set('search', 'XMAS')
        ->assertSee('Promo Natal')
        ->assertDontSee('Promo Lama');
});

test('vouchers are forbidden without read voucher', function () {
    actingAs(adminLaneUser());

    get(route('app.vouchers.index'))->assertForbidden();
});

test('vouchers are forbidden while the feature is off', function () {
    actingAs(adminLaneOwner());
    Feature::deactivate(VoucherFeature::class);

    get(route('app.vouchers.index'))->assertForbidden();
});

test('a voucher is created with the Filament rules', function () {
    actingAs(adminLaneOwner());
    adminLaneVoucher(['code' => 'TAKEN']);

    Livewire::test(Form::class)
        ->set('form.name', 'Hemat')
        ->set('form.code', 'TAKEN')
        ->set('form.type', 'percentage')
        ->set('form.nominal', 150)
        ->set('form.kuota', 10)
        ->set('form.start_date', '2026-12-10')
        ->set('form.expired', '2026-12-01')
        ->set('form.minimal_buying', 50000)
        ->call('save')
        ->assertHasErrors([
            'form.code',
            'form.nominal',
            'form.expired',
        ])
        ->set('form.code', 'HEMAT')
        ->set('form.nominal', 15)
        ->set('form.expired', '2026-12-31')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('app.vouchers.index'));

    expect(Voucher::where('code', 'HEMAT')->first())
        ->kuota->toBe(10)
        ->minimal_buying->toEqual(50000);
});

test('a voucher is updated and deleted', function () {
    actingAs(adminLaneOwner());
    $voucher = adminLaneVoucher();

    Livewire::test(Form::class, ['record' => $voucher->id])
        ->assertSet('form.code', 'DISC10')
        ->set('form.name', 'Diskon Baru')
        ->call('save')
        ->assertHasNoErrors();

    expect($voucher->fresh()->name)->toBe('Diskon Baru');

    Livewire::test(Index::class)
        ->call('deleteRecord', $voucher->id)
        ->assertDispatched('app-toast');

    expect(Voucher::find($voucher->id))->toBeNull();
});

test('deleting a voucher needs delete voucher', function () {
    $voucher = adminLaneVoucher();
    actingAs(adminLaneUser(['read voucher']));

    Livewire::test(Index::class)
        ->call('deleteRecord', $voucher->id)
        ->assertForbidden();
});

test('the voucher detail lists the sales that used the voucher in this shop', function () {
    actingAs(adminLaneOwner());
    $voucher = adminLaneVoucher([
        'name' => 'Promo Natal',
        'code' => 'XMAS',
    ]);
    $used = salesLaneSelling([
        'code' => 'SELLXMAS1',
        'voucher' => 'XMAS',
        'discount_price' => 5000,
    ]);
    salesLaneSelling([
        'code' => 'SELLOTHERVOUCHER',
        'voucher' => 'OTHER',
        'discount_price' => 3000,
    ]);
    salesLaneSelling(['code' => 'SELLNOVOUCHER']);
    $branch = Company::create([
        'name' => 'Cabang Voucher',
        'enabled' => true,
    ]);
    salesLaneSelling([
        'code' => 'SELLBRANCHXMAS',
        'voucher' => 'XMAS',
        'company_id' => $branch->id,
    ]);

    get(route('app.vouchers.show', ['record' => $voucher->id]))
        ->assertOk()
        ->assertSee('Promo Natal')
        ->assertSee('data-test="voucher-sellings"', false)
        ->assertSee('SELLXMAS1')
        ->assertSee(route('app.sellings.show', ['record' => $used->id]))
        ->assertDontSee('SELLOTHERVOUCHER')
        ->assertDontSee('SELLNOVOUCHER')
        ->assertDontSee('SELLBRANCHXMAS');

    Livewire::test(Show::class, ['record' => $voucher->id])
        ->assertSet('sellingSummary', [
            'count' => 1,
            'total' => 45000.0,
            'discount' => 5000.0,
        ])
        ->set('sellingSearch', 'NOPE')
        ->assertDontSee('SELLXMAS1');
});

test('the voucher sales need read selling', function () {
    $voucher = adminLaneVoucher();
    salesLaneSelling([
        'code' => 'SELLHIDDEN',
        'voucher' => 'DISC10',
    ]);
    actingAs(adminLaneUser(['read voucher']));

    get(route('app.vouchers.show', ['record' => $voucher->id]))
        ->assertOk()
        ->assertDontSee('data-test="voucher-sellings"', false)
        ->assertDontSee('SELLHIDDEN')
        ->assertDontSee('data-test="voucher-edit"', false);
});

test('the voucher detail needs read voucher', function () {
    $voucher = adminLaneVoucher();
    actingAs(adminLaneUser(['read selling']));

    get(route('app.vouchers.show', ['record' => $voucher->id]))->assertForbidden();
});

test('the voucher nominal is a money field only for a flat voucher', function () {
    actingAs(adminLaneOwner());

    Livewire::test(Form::class)
        ->set('form.type', 'flat')
        ->assertSee('data-test="voucher-nominal-money"', false)
        ->assertDontSee('data-test="voucher-nominal-percent"', false)
        ->set('form.type', 'percentage')
        ->assertSee('data-test="voucher-nominal-percent"', false)
        ->assertDontSee('data-test="voucher-nominal-money"', false);
});
