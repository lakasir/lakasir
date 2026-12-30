<?php

use App\Features\ProductInitialPrice;
use App\Filament\Tenant\Pages\Cashier;
use App\Filament\Tenant\Pages\CashierReport;
use App\Filament\Tenant\Pages\ProductReport;
use App\Filament\Tenant\Pages\PurchasingReport;
use App\Filament\Tenant\Pages\SellingReport;
use App\Filament\Tenant\Resources\ProductResource\Pages\EditProduct;
use App\Filament\Tenant\Resources\ProductResource\Pages\ListProducts;
use App\Filament\Tenant\Resources\ProductResource\Pages\ViewProduct;
use App\Filament\Tenant\Resources\ProductResource\RelationManagers\SellingDetailsRelationManager as ProductSellings;
use App\Filament\Tenant\Resources\ProductResource\RelationManagers\StocksRelationManager as ProductStocks;
use App\Filament\Tenant\Resources\ProductResource\Widgets\StatsProduct;
use App\Filament\Tenant\Resources\PurchasingResource\Pages\EditPurchasing;
use App\Filament\Tenant\Resources\PurchasingResource\Pages\ViewPurchasing;
use App\Filament\Tenant\Resources\PurchasingResource\RelationManagers\StocksRelationManager as PurchasingStocks;
use App\Filament\Tenant\Resources\SellingDetailResource\RelationManagers\SellingDetailsRelationManager;
use App\Filament\Tenant\Resources\SellingResource\Pages\ListSellings;
use App\Filament\Tenant\Resources\SellingResource\Pages\ViewSelling;
use App\Filament\Tenant\Resources\SupplierResource\Pages\EditSupplier;
use App\Filament\Tenant\Resources\SupplierResource\RelationManagers\PurchasingsRelationManager;
use App\Livewire\UnlockInitialPrice;
use App\Models\Company;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Product;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Models\Tenants\Stock;
use App\Models\Tenants\Supplier;
use App\Models\Tenants\User;
use App\Services\Tenants\InitialPriceLock;
use App\Services\Tenants\ReportPdf;
use Filament\Facades\Filament;
use Illuminate\Http\Response;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Feature::activate(ProductInitialPrice::class);
    Setting::set('secure_initial_price_enabled', true);
    $this->user = User::firstOrFail();
    $this->user->update(['password' => bcrypt('password')]);
    actingAs($this->user);
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
    $this->product = Product::factory()->create([
        'initial_price' => 4321,
        'selling_price' => 8000,
        'stock' => 10,
        'type' => 'product',
        'is_non_stock' => false,
    ]);
    $this->supplier = Supplier::create(['name' => 'Supplier']);
    $this->purchasing = Purchasing::create([
        'user_id' => $this->user->id,
        'supplier_id' => $this->supplier->id,
        'payment_method_id' => PaymentMethod::firstOrFail()->id,
        'number' => 'PO-1',
        'date' => now('Asia/Jakarta')->toDateString(),
        'due_date' => now('Asia/Jakarta')->toDateString(),
        'total_initial_price' => 12963,
        'total_selling_price' => 24000,
        'status' => 'pending',
    ]);
    Stock::factory()->create([
        'product_id' => $this->product->id,
        'purchasing_id' => $this->purchasing->id,
        'stock' => 3,
        'init_stock' => 3,
        'initial_price' => 4321,
        'selling_price' => 8000,
        'is_ready' => false,
    ]);
    $this->selling = Selling::create([
        'date' => now(),
        'payed_money' => 16000,
        'money_changes' => 0,
        'total_price' => 16000,
        'total_cost' => 8642,
        'total_qty' => 2,
        'payment_method_id' => PaymentMethod::firstOrFail()->id,
    ]);
    $this->selling->sellingDetails()->create([
        'product_id' => $this->product->id,
        'qty' => 2,
        'price' => 16000,
        'cost' => 8642,
        'discount_price' => 0,
    ]);
});

/**
 * Whether the cost, its total or the profit is anywhere in what the browser gets.
 */
function panelShowsCost(mixed $screen): bool
{
    $sent = is_string($screen) ? $screen : json_encode([
        $screen->html(),
        $screen->snapshot,
        $screen->effects,
    ], JSON_UNESCAPED_UNICODE);

    return preg_match('/(?<![\d.])(4321|8642|12963|7358|3679)(?!\d)/', preg_replace('/(?<=\d)[.,](?=\d{3}(?!\d))/', '', $sent)) === 1;
}

/**
 * @return array<string, array{0: Closure}>
 */
function costScreens(): array
{
    $period = [
        'start_date' => now('Asia/Jakarta')->toDateString(),
        'end_date' => now('Asia/Jakarta')->toDateString(),
    ];
    $manager = fn (string $class, Closure $owner, string $page): array => [fn () => Livewire::test($class, [
        'ownerRecord' => $owner(),
        'pageClass' => $page,
    ])];

    return [
        'product list' => [fn () => Livewire::test(ListProducts::class)],
        'product view' => [fn () => Livewire::test(ViewProduct::class, ['record' => test()->product->id])],
        'product form' => [fn () => Livewire::test(EditProduct::class, ['record' => test()->product->id])],
        'product sales' => $manager(ProductSellings::class, fn () => test()->product, ViewProduct::class),
        'product stock' => $manager(ProductStocks::class, fn () => test()->product, ViewProduct::class),
        'purchase items' => $manager(PurchasingStocks::class, fn () => test()->purchasing, ViewPurchasing::class),
        'purchase form' => [fn () => Livewire::test(EditPurchasing::class, ['record' => test()->purchasing->id])],
        'supplier purchases' => $manager(PurchasingsRelationManager::class, fn () => test()->supplier, EditSupplier::class),
        'sale list' => [fn () => Livewire::test(ListSellings::class)],
        'sale view' => [fn () => Livewire::test(ViewSelling::class, ['record' => test()->selling->id])],
        'sale items' => $manager(SellingDetailsRelationManager::class, fn () => test()->selling, ViewSelling::class),
        'selling report' => [fn () => Livewire::test(SellingReport::class, ['data' => $period])],
        'product report' => [fn () => Livewire::test(ProductReport::class, ['data' => $period])],
        'cashier report' => [fn () => Livewire::test(CashierReport::class, ['data' => $period])],
    ];
}

test('the panel sends the cost only after an unlock', function (Closure $open) {
    expect(panelShowsCost($open()))->toBeFalse();

    expect(InitialPriceLock::unlock($this->user, 'password'))->toBeNull()
        ->and(panelShowsCost($open()))->toBeTrue();
})->with(fn () => costScreens());

test('the product statistics hide the profit', function () {
    Livewire::test(StatsProduct::class, ['product' => $this->product])
        ->assertSeeInOrder([
            __('Net Profit'),
            InitialPriceLock::MASK,
        ]);
});

test('an approved purchase and its report hide the cost', function () {
    $this->purchasing->update(['status' => 'approved']);
    $open = fn () => Livewire::test(PurchasingReport::class, ['data' => [
        'start_date' => $this->purchasing->date,
        'end_date' => $this->purchasing->date,
    ]]);

    expect(panelShowsCost($open()))->toBeFalse();

    InitialPriceLock::unlock($this->user, 'password');

    expect(panelShowsCost($open()))->toBeTrue();
});

test('the report PDFs hide the cost', function (string $type) {
    $this->purchasing->update(['status' => 'approved']);
    $rendered = '';
    $this->mock(ReportPdf::class)->shouldReceive('render')->andReturnUsing(function (string $view, array $data) use (&$rendered) {
        $rendered = view($view, $data)->render();

        return new Response;
    });
    $url = "/member/{$type}-report/generate";

    $this->get($url)->assertOk();
    expect($rendered)->toContain(InitialPriceLock::MASK)
        ->and(panelShowsCost($rendered))->toBeFalse();

    InitialPriceLock::unlock($this->user, 'password');
    $this->get($url)->assertOk();
    expect(panelShowsCost($rendered))->toBeTrue();
})->with([
    'selling',
    'product',
    'cashier',
    'purchasing',
]);

test('the page of a purchase does not carry the cost', function () {
    expect(panelShowsCost(Livewire::test(ViewPurchasing::class, ['record' => $this->purchasing->id])))->toBeFalse();
});

test('the cashier report of the API hides the cost', function () {
    $this->mock(ReportPdf::class)->shouldReceive('render')->once()->andReturnUsing(function (string $view, array $data) {
        expect(panelShowsCost(view($view, $data)->render()))->toBeFalse();

        return new Response;
    });

    $this->postJson('/api/report/cashier')->assertOk();
});

test('the receipt of a new sale does not carry the cost', function () {
    CartItem::factory()->create([
        'user_id' => $this->user->id,
        'product_id' => $this->product->id,
        'qty' => 1,
        'price' => 8000,
        'discount_price' => 0,
    ]);

    $page = Livewire::test(Cashier::class)
        ->set('cartDetail.payed_money', 8000)
        ->set('cartDetail.payment_method_id', PaymentMethod::firstOrFail()->id)
        ->set('cartDetail.discount_price', '0')
        ->call('proceedThePayment')
        ->assertDispatched('selling-created');

    expect(panelShowsCost($page))->toBeFalse();
});

test('a hidden cost is kept on save and says nothing about the selling price', function () {
    $answers = collect([
        100,
        9000,
    ])->map(function (int $price) {
        $page = Livewire::test(EditProduct::class, ['record' => $this->product->id])
            ->assertFormFieldIsHidden('initial_price')
            ->fillForm(['selling_price' => $price])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($this->product->fresh())->selling_price->toEqual($price)->initial_price->toEqual(4321)
            ->and(panelShowsCost($page))->toBeFalse();

        return collect(session()->pull('filament.notifications'))->pluck('title')->all();
    });

    expect($answers[0])->toBe([__('Saved. The initial price is hidden, so it was not compared with the selling price.')])
        ->and($answers[1])->toBe($answers[0]);
});

test('stock and purchase items are not entered while the cost is hidden', function () {
    $open = fn (string $class, mixed $owner, string $page) => Livewire::test($class, [
        'ownerRecord' => $owner,
        'pageClass' => $page,
    ]);
    $batch = $this->product->stocks()->firstOrFail();

    $open(ProductStocks::class, $this->product, ViewProduct::class)
        ->assertTableActionHidden('create')
        ->assertTableActionHidden('edit', $batch);
    $open(PurchasingStocks::class, $this->purchasing, ViewPurchasing::class)->assertTableActionHidden('create');

    InitialPriceLock::unlock($this->user, 'password');

    $open(ProductStocks::class, $this->product, ViewProduct::class)
        ->assertTableActionVisible('create')
        ->assertTableActionVisible('edit', $batch);
    $open(PurchasingStocks::class, $this->purchasing, ViewPurchasing::class)->assertTableActionVisible('create');
});

test('the button in the topbar unlocks for fifteen minutes in this shop only', function () {
    $this->get('/member/products')->assertOk()->assertSee('data-test="unlock-initial-price"', false);

    Livewire::test(UnlockInitialPrice::class)
        ->set('password', 'wrong')
        ->call('unlock')
        ->assertHasErrors('password')
        ->assertNoRedirect();
    expect(InitialPriceLock::locked())->toBeTrue();

    Livewire::test(UnlockInitialPrice::class)
        ->set('password', 'password')
        ->call('unlock')
        ->assertHasNoErrors()
        ->assertRedirect();
    expect(InitialPriceLock::locked())->toBeFalse();
    $this->get('/member/products')->assertOk()->assertDontSee('data-test="unlock-initial-price"', false);

    $shop = Company::getCurrent();
    Company::create(['name' => 'Toko B'])->makeCurrent();
    Setting::set('secure_initial_price_enabled', true);
    expect(InitialPriceLock::locked())->toBeTrue();
    $shop->makeCurrent();
    expect(InitialPriceLock::locked())->toBeFalse();

    $this->travel(16)->minutes();
    expect(InitialPriceLock::locked())->toBeTrue();
});

test('a secure password replaces the login password and five attempts are allowed', function () {
    $this->user->secureInitialPrice()->create(['password' => bcrypt('secret')]);

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        expect(InitialPriceLock::unlock($this->user, 'password'))->toBe(__('The password is not valid.'));
    }

    expect(InitialPriceLock::unlock($this->user, 'secret'))->toContain('15')
        ->and(InitialPriceLock::locked())->toBeTrue();

    $this->travel(16)->minutes();
    expect(InitialPriceLock::unlock($this->user, 'secret'))->toBeNull();
});

test('nothing is hidden while the setting is off', function () {
    Setting::set('secure_initial_price_enabled', false);

    expect(InitialPriceLock::locked())->toBeFalse()
        ->and(panelShowsCost(Livewire::test(ListProducts::class)))->toBeTrue();
});
