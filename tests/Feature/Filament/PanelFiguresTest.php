<?php

use App\Filament\Tenant\Resources\ProductResource\Pages\ViewProduct;
use App\Filament\Tenant\Resources\ProductResource\RelationManagers\PriceUnitsRelationManager;
use App\Filament\Tenant\Resources\ProductResource\Widgets\StatsProduct;
use App\Filament\Tenant\Resources\PurchasingResource\Pages\ListPurchasings;
use App\Filament\Tenant\Widgets\ExpiredProduct;
use App\Models\Company;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\PriceUnit;
use App\Models\Tenants\Product;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Stock;
use App\Models\Tenants\Supplier;
use App\Models\Tenants\Table;
use App\Models\Tenants\User;
use App\Services\Tenants\PurchasingService;
use App\Services\Tenants\SellingService;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    actingAs(User::firstOrFail());
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
    $this->product = Product::factory()->create([
        'initial_price' => 6000,
        'selling_price' => 10000,
        'stock' => 50,
    ]);
});

afterEach(fn () => Carbon::setTestNow());

function panelUnits(Product $product)
{
    return Livewire::test(PriceUnitsRelationManager::class, [
        'ownerRecord' => $product,
        'pageClass' => ViewProduct::class,
    ]);
}

function panelSale(array $sale = [], array $line = []): Selling
{
    $selling = Selling::create(array_merge([
        'date' => now(),
        'payed_money' => 105000,
        'money_changes' => 0,
        'total_price' => 110000,
        'tax' => 10,
        'tax_price' => 10000,
        'discount_price' => 5000,
        'total_discount_per_item' => 0,
        'total_qty' => 1,
    ], $sale));
    $selling->sellingDetails()->create(array_merge([
        'product_id' => test()->product->id,
        'qty' => 10,
        'price' => 100000,
        'cost' => 60000,
        'discount_price' => 0,
    ], $line));

    return $selling;
}

test('a price unit must hold more than zero', function (int $size) {
    panelUnits($this->product)
        ->callTableAction('create', data: [
            'unit' => 'box',
            'stock' => $size,
            'selling_price' => 90000,
        ])
        ->assertHasTableActionErrors(['stock']);

    expect(fn () => $this->product->priceUnits()->create([
        'unit' => 'box',
        'stock' => $size,
        'selling_price' => 90000,
    ]))->toThrow(ValidationException::class)
        ->and(PriceUnit::count())->toBe(0);
})->with([
    0,
    -1,
]);

test('a price unit without a size holds one', function () {
    $unit = $this->product->priceUnits()->create([
        'unit' => 'pcs',
        'selling_price' => 9000,
    ]);

    expect((float) $unit->fresh()->stock)->toBe(1.0);
});

test('a price unit that was sold stays, an unused one can be deleted', function () {
    $sold = $this->product->priceUnits()->create([
        'unit' => 'box',
        'stock' => 10,
        'selling_price' => 90000,
    ]);
    $unused = $this->product->priceUnits()->create([
        'unit' => 'bag',
        'stock' => 5,
        'selling_price' => 45000,
    ]);
    panelSale(line: ['price_unit_id' => $sold->id]);

    panelUnits($this->product)
        ->callTableAction('delete', $sold)
        ->assertNotified(__('This price unit is used in a sale or an open order and cannot be deleted.'))
        ->callTableAction('delete', $unused);

    expect(PriceUnit::pluck('id')->all())->toBe([$sold->id]);
});

test('the invoice adds up when the sale has tax', function () {
    $selling = panelSale();

    $html = $this->get("/member/sellings/{$selling->id}")->assertOk()->getContent();
    $text = preg_replace('/\s+/u', ' ', strip_tags($html));

    expect($text)
        ->toContain(preg_replace('/\s+/u', ' ', __('Subtotal').' '.Number::currency(100000, 'IDR').' '.__('Discount').' '.Number::currency(5000, 'IDR')))
        ->and(html_entity_decode($html))->toContain('moneyFormat(selling.total_price - selling.tax_price)');
});

test('the product page calls profit profit', function () {
    panelSale();

    Livewire::test(StatsProduct::class, ['product' => $this->product])
        ->assertSeeInOrder([
            __('Net Profit'),
            '40K',
        ])
        ->assertDontSee(__('Revenue'));
});

test('the expiring list shows stock on hand, the first to expire on top', function () {
    $expiry = function (string $name, array $batches): void {
        $product = Product::factory()->create([
            'name' => $name,
            'stock' => 0,
        ]);
        foreach ($batches as [$stock, $days]) {
            Stock::factory()->create([
                'product_id' => $product->id,
                'stock' => $stock,
                'expired' => now()->addDays($days)->toDateString(),
            ]);
        }
    };
    $expiry('Later', [[5, 15]]);
    $expiry('Sold out', [[0, 1]]);
    $expiry('Urgent', [
        [0, 1],
        [5, 2],
        [5, 18],
    ]);

    $records = Livewire::test(ExpiredProduct::class)->instance()->getTableRecords();

    expect($records->pluck('name')->all())->toBe([
        'Urgent',
        'Later',
    ])
        ->and($records->first()->expired_stock->expired)->toBe(now()->addDays(2)->toDateString());
});

test('purchase numbers differ within one second and use the local day', function () {
    Carbon::setTestNow('2026-12-25 20:00:00');
    $numbers = collect(range(1, 4))->map(fn (): string => Purchasing::create([
        'supplier_id' => Supplier::firstOrCreate(['name' => 'Supplier'])->id,
        'payment_method_id' => PaymentMethod::firstOrFail()->id,
        'number' => (new PurchasingService)->generateNumber('PO'),
        'date' => '2026-12-26',
        'due_date' => '2026-12-26',
        'total_initial_price' => 0,
        'total_selling_price' => 0,
    ])->number);

    expect($numbers->unique()->count())->toBe(4)
        ->and($numbers->first())->toBe('PO-2026122600000001');
});

test('a new sale refuses a deleted payment method, table or product', function (string $field) {
    $method = PaymentMethod::create([
        'name' => 'Old',
        'is_cash' => true,
        'is_debit' => false,
        'is_credit' => false,
        'is_wallet' => false,
    ]);
    $table = Table::create(['number' => '1']);
    $input = [
        'friend_price' => false,
        'payment_method_id' => $method->id,
        'table_id' => $table->id,
        'payed_money' => 10000,
        'products' => [
            [
                'product_id' => $this->product->id,
                'qty' => 1,
            ],
        ],
    ];
    match ($field) {
        'payment_method_id' => $method->delete(),
        'table_id' => $table->delete(),
        default => $this->product->delete(),
    };

    $this->postJson('/api/transaction/selling', $input)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(Selling::count())->toBe(0);
})->with([
    'payment_method_id',
    'table_id',
    'products.0.product_id',
]);

test('a sale the till already took still accepts a deleted payment method', function () {
    $method = PaymentMethod::create([
        'name' => 'Old',
        'is_cash' => true,
        'is_debit' => false,
        'is_credit' => false,
        'is_wallet' => false,
    ]);
    $input = [
        'friend_price' => false,
        'payment_method_id' => $method->id,
        'payed_money' => 15000,
        'products' => [
            [
                'product_id' => $this->product->id,
                'qty' => 1,
            ],
        ],
    ];
    $method->delete();
    $service = app(SellingService::class);

    expect(Validator::make($input, $service->rules($input, replay: true))->passes())->toBeTrue()
        ->and(Validator::make($input, $service->rules($input))->passes())->toBeFalse()
        ->and($service->calculate($input)['money_changes'])->toBe(5000.0);
});

test('an old price unit of size zero cannot be sold', function () {
    $unit = $this->product->priceUnits()->create([
        'unit' => 'box',
        'selling_price' => 90000,
    ]);
    PriceUnit::whereKey($unit->id)->update(['stock' => 0]);

    $this->postJson('/api/transaction/selling', [
        'friend_price' => false,
        'payment_method_id' => PaymentMethod::firstOrFail()->id,
        'payed_money' => 90000,
        'products' => [
            [
                'product_id' => $this->product->id,
                'qty' => 1,
                'price_unit_id' => $unit->id,
            ],
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors('products.0.price_unit_id');

    expect(Selling::count())->toBe(0);
});

test('the purchase list filters plain dates in every timezone', function (string $timezone) {
    Company::getCurrent()->update(['timezone' => $timezone]);
    foreach (['2026-12-24', '2026-12-25', '2026-12-26', '2026-12-27'] as $date) {
        Purchasing::create([
            'supplier_id' => Supplier::firstOrCreate(['name' => 'Supplier'])->id,
            'payment_method_id' => PaymentMethod::firstOrFail()->id,
            'number' => 'PO-'.$date,
            'date' => $date,
            'due_date' => $date,
            'total_initial_price' => 0,
            'total_selling_price' => 0,
            'status' => 'pending',
        ]);
    }

    Livewire::test(ListPurchasings::class)
        ->filterTable('date', [
            'start_date' => '2026-12-25',
            'end_date' => '2026-12-26',
        ])
        ->assertCountTableRecords(2)
        ->filterTable('date', [
            'start_date' => '2026-12-25',
            'end_date' => null,
        ])
        ->assertCountTableRecords(3);
})->with([
    'Asia/Jakarta',
    'America/New_York',
]);
