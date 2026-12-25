<?php

use App\Features\Purchasing as PurchasingFeature;
use App\Features\Supplier as SupplierFeature;
use App\Livewire\App\Purchasings\Show;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Supplier;
use App\Models\Tenants\User;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Feature::activate(PurchasingFeature::class);
    Feature::activate(SupplierFeature::class);
});

function formsIntegrationPurchasing(): Purchasing
{
    $paymentMethod = PaymentMethod::query()->where('is_credit', false)->first()
        ?? PaymentMethod::create([
            'name' => 'Cash',
            'is_credit' => false,
        ]);

    return Purchasing::create([
        'supplier_id' => Supplier::create([
            'name' => 'PT Sumber',
            'phone_number' => '081234567890',
        ])->getKey(),
        'payment_method_id' => $paymentMethod->getKey(),
        'user_id' => User::firstOrFail()->getKey(),
        'number' => 'PO-FORMS-'.uniqid(),
        'date' => now()->toDateString(),
        'due_date' => now()->addWeek()->toDateString(),
        'total_initial_price' => 0,
        'total_selling_price' => 0,
    ]);
}

test('the purchasing item sheet renders the product combobox', function () {
    actingAs(User::firstOrFail());
    $purchasing = formsIntegrationPurchasing();

    get(route('app.purchasings.show', ['record' => $purchasing->id]))
        ->assertOk()
        ->assertSee('data-test="combobox-item.product_id"', false)
        ->assertSee('role="combobox"', false);
});

test('the purchasing product search matches name, sku and active barcode', function () {
    actingAs(User::firstOrFail());
    $purchasing = formsIntegrationPurchasing();
    $kopi = formsIntegrationProduct([
        'name' => 'Kopi Bubuk',
        'sku' => 'KOPI-01',
    ]);
    $teh = formsIntegrationProduct([
        'name' => 'Teh Celup',
        'sku' => 'TEH-01',
    ]);
    $teh->barcodes()->create([
        'code' => '8991002003',
        'type' => 'secondary',
        'is_active' => true,
    ]);
    formsIntegrationProduct([
        'name' => 'Gula Pasir',
        'sku' => 'GULA-01',
    ])
        ->barcodes()->create([
            'code' => '7770001',
            'type' => 'secondary',
            'is_active' => false,
        ]);

    $screen = Livewire::test(Show::class, ['record' => $purchasing->id]);
    $search = fn (string $query) => collect($screen->instance()->searchProducts($query));

    expect($search('kopi')->pluck('value')->all())->toBe([$kopi->id])
        ->and($search('kopi')->first())->toMatchArray(['label' => 'Kopi Bubuk'])
        ->and($search('kopi')->first()['description'])->toContain('KOPI-01')
        ->and($search('TEH-01')->pluck('value')->all())->toBe([$teh->id])
        ->and($search('8991002003')->pluck('value')->all())->toBe([$teh->id])
        ->and($search('7770001')->all())->toBe([])
        ->and($search('')->count())->toBe(3);
});

test('picking a product through the combobox or a scanned code fills the item', function () {
    actingAs(User::firstOrFail());
    $purchasing = formsIntegrationPurchasing();
    $kopi = formsIntegrationProduct([
        'name' => 'Kopi Bubuk',
        'initial_price' => 5000,
        'selling_price' => 8000,
    ]);
    $teh = formsIntegrationProduct([
        'name' => 'Teh Celup',
        'initial_price' => 2000,
        'selling_price' => 3000,
    ]);
    $teh->barcodes()->create([
        'code' => '8991002003',
        'type' => 'secondary',
        'is_active' => true,
    ]);

    Livewire::test(Show::class, ['record' => $purchasing->id])
        ->call('openAddItem')
        ->set('item.product_id', $kopi->id)
        ->assertSet('item.initial_price', 5000.0)
        ->assertSet('item.selling_price', 8000.0)
        ->assertSee('Kopi Bubuk')
        ->call('selectProductByCode', '8991002003')
        ->assertSet('item.product_id', $teh->id)
        ->assertSet('item.initial_price', 2000.0)
        ->call('selectProductByCode', 'NOPE')
        ->assertDispatched('app-toast')
        ->assertSet('item.product_id', $teh->id)
        ->set('item.product_id', null)
        ->assertSet('item.product_id', null)
        ->set('item.product_id', $kopi->id)
        ->set('item.stock', 3)
        ->call('saveItem')
        ->assertHasNoErrors();

    expect($purchasing->stocks()->where('product_id', $kopi->id)->exists())->toBeTrue();
});
