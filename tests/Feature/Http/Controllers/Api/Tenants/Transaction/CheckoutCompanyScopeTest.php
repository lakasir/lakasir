<?php

use App\Models\Company;
use App\Models\Tenants\Member;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\PriceUnit;
use App\Models\Tenants\Product;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Table;
use App\Models\Tenants\User;
use App\Services\Tenants\CheckoutProducts;
use App\Services\Tenants\SellingService;
use Illuminate\Validation\ValidationException;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

function scopeRows(): array
{
    $product = Product::factory()->create([
        'initial_price' => 10000,
        'selling_price' => 20000,
        'stock' => 100,
    ]);

    return [
        'product_id' => $product->id,
        'member_id' => Member::factory()->create()->id,
        'table_id' => Table::create(['number' => 1])->id,
        'payment_method_id' => PaymentMethod::create([
            'name' => 'Tunai '.Company::currentId(),
            'is_cash' => true,
            'is_debit' => false,
            'is_credit' => false,
            'is_wallet' => false,
        ])->id,
        'price_unit_id' => PriceUnit::create([
            'product_id' => $product->id,
            'unit' => 'box',
            'stock' => 2,
            'selling_price' => 35000,
        ])->id,
    ];
}

function scopeInput(array $rows): array
{
    return [
        'friend_price' => false,
        'payed_money' => 100000,
        'member_id' => $rows['member_id'],
        'table_id' => $rows['table_id'],
        'payment_method_id' => $rows['payment_method_id'],
        'products' => [
            [
                'product_id' => $rows['product_id'],
                'price_unit_id' => $rows['price_unit_id'],
                'qty' => 1,
            ],
        ],
    ];
}

beforeEach(function () {
    $shop = Company::firstOrFail();
    $this->own = scopeRows();
    Company::create(['name' => 'Toko B'])->makeCurrent();
    $this->foreign = scopeRows();
    $shop->makeCurrent();
    actingAs(User::firstOrFail());
});

test('a sale with the rows of this shop is stored', function () {
    $this->postJson('/api/transaction/selling', scopeInput($this->own))->assertOk();

    expect(Selling::firstOrFail()->table_id)->toBe($this->own['table_id']);
});

test('a sale refuses an id of another shop', function (string $key, string $error) {
    $input = scopeInput(array_merge($this->own, [$key => $this->foreign[$key]]));

    $this->postJson('/api/transaction/selling', $input)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$error]);

    app()->forgetInstance(CheckoutProducts::class);

    expect(fn () => app(SellingService::class)->checkout($input))->toThrow(ValidationException::class)
        ->and(Selling::withoutGlobalScopes()->count())->toBe(0);
})->with([
    ['member_id', 'member_id'],
    ['table_id', 'table_id'],
    ['payment_method_id', 'payment_method_id'],
    ['product_id', 'products.0.product_id'],
    ['price_unit_id', 'products.0.price_unit_id'],
]);
