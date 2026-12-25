<?php

use App\Enums\SalesChannel;
use App\Features\PaymentMethod as PaymentMethodFeature;
use App\Features\Purchasing as PurchasingFeature;
use App\Livewire\App\PaymentMethods\Form;
use App\Livewire\App\PaymentMethods\Index;
use App\Livewire\App\PaymentMethods\Show;
use App\Models\Company;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Supplier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';
require_once __DIR__.'/../Sales/helpers.php';

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Feature::activate(PaymentMethodFeature::class);
});

test('the payment method list renders with its usage badges', function () {
    actingAs(adminLaneOwner());
    PaymentMethod::create([
        'name' => 'Transfer BCA',
        'is_cash' => false,
        'is_debit' => true,
    ]);

    get(route('app.payment-methods.index'))->assertOk()->assertSee('Transfer BCA');

    Livewire::test(Index::class)->set('search', 'BCA')->assertSee('Transfer BCA');
});

test('payment methods are forbidden without read payment method', function () {
    actingAs(adminLaneUser());

    get(route('app.payment-methods.index'))->assertForbidden();
});

test('payment methods are forbidden while the feature is off', function () {
    actingAs(adminLaneOwner());
    Feature::deactivate(PaymentMethodFeature::class);

    get(route('app.payment-methods.index'))->assertForbidden();
});

test('a payment method is created with a channel, cash and QRIS exclude each other', function () {
    actingAs(adminLaneOwner());

    Livewire::test(Form::class)
        ->set('form.name', 'GoFood Pay')
        ->set('form.channel', SalesChannel::GoFood->value)
        ->set('form.is_cash', true)
        ->set('form.is_qris', true)
        ->assertSet('form.is_cash', false)
        ->call('save')
        ->assertHasErrors('qrisImage')
        ->set('form.is_qris', false)
        ->set('form.is_wallet', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('app.payment-methods.index'));

    $method = PaymentMethod::where('name', 'GoFood Pay')->firstOrFail();
    expect($method->channel)->toBe(SalesChannel::GoFood)
        ->and($method->is_wallet)->toBeTrue()
        ->and($method->is_qris)->toBeFalse();
});

test('a QRIS payment method stores its image', function () {
    Storage::fake(config('filesystems.upload_disk'));
    actingAs(adminLaneOwner());

    Livewire::test(Form::class)
        ->set('form.name', 'QRIS Toko')
        ->set('form.is_qris', true)
        ->set('qrisImage', UploadedFile::fake()->image('qris.png'))
        ->call('save')
        ->assertHasNoErrors();

    $method = PaymentMethod::where('name', 'QRIS Toko')->firstOrFail();
    expect($method->qris_image)->toStartWith('qris/');
    Storage::disk(config('filesystems.upload_disk'))->assertExists($method->qris_image);
});

test('a payment method is deleted and restored', function () {
    actingAs(adminLaneOwner());
    $method = PaymentMethod::create([
        'name' => 'Sekali Pakai',
        'is_cash' => false,
    ]);

    Livewire::test(Index::class)
        ->call('deleteRecord', $method->id)
        ->assertDispatched('app-toast', type: 'success');

    expect(PaymentMethod::find($method->id))->toBeNull();

    Livewire::test(Index::class)
        ->set('filters.trashed', 'only')
        ->assertSee('Sekali Pakai')
        ->call('restore', $method->id);

    expect(PaymentMethod::find($method->id))->not->toBeNull();
});

test('the last payment method cannot be deleted', function () {
    actingAs(adminLaneOwner());
    $keep = PaymentMethod::query()->firstOrFail();
    PaymentMethod::whereKeyNot($keep->id)->get()->each->forceDelete();

    Livewire::test(Index::class)
        ->call('deleteRecord', $keep->id)
        ->assertDispatched('app-toast', type: 'danger');

    expect(PaymentMethod::find($keep->id))->not->toBeNull();
});

test('the payment method detail lists its sales and purchases in this shop', function () {
    actingAs(adminLaneOwner());
    Feature::activate(PurchasingFeature::class);
    $method = PaymentMethod::create([
        'name' => 'Transfer BCA',
        'is_cash' => false,
        'is_debit' => true,
    ]);
    $other = PaymentMethod::create([
        'name' => 'Dompet',
        'is_cash' => false,
        'is_wallet' => true,
    ]);
    $paid = salesLaneSelling([
        'code' => 'SELLBCA1',
        'payment_method_id' => $method->id,
    ]);
    salesLaneSelling([
        'code' => 'SELLBCA2',
        'payment_method_id' => $method->id,
        'total_price' => 20000,
    ]);
    salesLaneSelling([
        'code' => 'SELLWALLET',
        'payment_method_id' => $other->id,
    ]);
    $branch = Company::create([
        'name' => 'Cabang Bayar',
        'enabled' => true,
    ]);
    salesLaneSelling([
        'code' => 'SELLBRANCHBCA',
        'payment_method_id' => $method->id,
        'company_id' => $branch->id,
    ]);
    $supplier = Supplier::create([
        'name' => 'PT Sumber',
        'phone_number' => '0811',
    ]);
    $purchasing = Purchasing::create([
        'supplier_id' => $supplier->id,
        'number' => 'PO-BCA-1',
        'date' => now(),
        'due_date' => now()->addWeek(),
        'total_initial_price' => 75000,
        'total_selling_price' => 90000,
        'payment_method_id' => $method->id,
    ]);

    get(route('app.payment-methods.show', ['record' => $method->id]))
        ->assertOk()
        ->assertSee('Transfer BCA')
        ->assertSee('data-test="payment-method-sellings"', false)
        ->assertSee('SELLBCA1')
        ->assertSee('SELLBCA2')
        ->assertSee(route('app.sellings.show', ['record' => $paid->id]))
        ->assertDontSee('SELLWALLET')
        ->assertDontSee('SELLBRANCHBCA')
        ->assertSee('data-test="payment-method-purchasings"', false)
        ->assertSee('PO-BCA-1')
        ->assertSee(route('app.purchasings.show', ['record' => $purchasing->id]));

    Livewire::test(Show::class, ['record' => $method->id])
        ->assertSet('sellingSummary', [
            'count' => 2,
            'total' => 70000.0,
            'discount' => 0.0,
        ])
        ->assertSet('purchasingSummary', [
            'count' => 1,
            'total' => 75000.0,
        ]);
});

test('the payment method transactions need read selling and read purchasing', function () {
    Feature::activate(PurchasingFeature::class);
    $method = PaymentMethod::create([
        'name' => 'Transfer BCA',
        'is_cash' => false,
    ]);
    salesLaneSelling([
        'code' => 'SELLHIDDEN',
        'payment_method_id' => $method->id,
    ]);
    actingAs(adminLaneUser(['read payment method']));

    get(route('app.payment-methods.show', ['record' => $method->id]))
        ->assertOk()
        ->assertDontSee('data-test="payment-method-sellings"', false)
        ->assertDontSee('data-test="payment-method-purchasings"', false)
        ->assertDontSee('SELLHIDDEN')
        ->assertDontSee('data-test="payment-method-edit"', false);
});

test('the payment method list links to the detail screen', function () {
    actingAs(adminLaneOwner());
    $method = PaymentMethod::create([
        'name' => 'Transfer BCA',
        'is_cash' => false,
    ]);

    get(route('app.payment-methods.index'))->assertOk()->assertSee(route('app.payment-methods.show', ['record' => $method->id]));
});
