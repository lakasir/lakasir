<?php

use App\Features\ProductInitialPrice;
use App\Features\Purchasing as PurchasingFeature;
use App\Livewire\App\Products\Form as ProductForm;
use App\Livewire\App\Products\Show as ProductShow;
use App\Livewire\App\Purchasings\Show as PurchasingShow;
use App\Models\Tenants\Setting;
use App\Models\Tenants\Stock;
use Laravel\Pennant\Feature;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

require_once __DIR__.'/../Purchasing/helpers.php';
require_once __DIR__.'/../Sales/helpers.php';

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Feature::activate(ProductInitialPrice::class);
    Feature::activate(PurchasingFeature::class);
    Setting::set('secure_initial_price_enabled', true);
    actingAs(purchasingLaneOwner());
    $this->product = purchasingLaneProduct([
        'initial_price' => 4321,
        'selling_price' => 8000,
    ]);
});

function hiddenCostLaneAssertHidden(Testable $screen, string $digits = '4321'): void
{
    $sent = json_encode([
        $screen->html(),
        $screen->snapshot,
        $screen->effects,
        $screen->errors()->toArray(),
    ]);

    expect(preg_replace('/(?<=\d)[.,](?=\d{3}(?!\d))/', '', $sent))->not->toContain($digits);
}

test('a refused purchasing item does not reveal the hidden cost price', function (bool $editing) {
    $purchasing = purchasingLanePurchasing();
    $stock = Stock::create([
        'product_id' => $this->product->id,
        'purchasing_id' => $purchasing->id,
        'stock' => 3,
        'init_stock' => 3,
        'initial_price' => 4321,
        'selling_price' => 8000,
        'date' => now(),
        'is_ready' => false,
    ]);
    $screen = Livewire::test(PurchasingShow::class, ['record' => $purchasing->id]);
    $editing ? $screen->call('openEditItem', $stock->id) : $screen->call('openAddItem')->set('item.product_id', $this->product->id);

    $screen->set('item.selling_price', 9000)->set('item.stock', 0)->call('saveItem')->assertHasErrors('item.stock');
    hiddenCostLaneAssertHidden($screen);

    $screen->set('item.stock', 2)->call('saveItem')->assertHasNoErrors();
    hiddenCostLaneAssertHidden($screen);

    expect($purchasing->stocks()->latest('id')->first())->initial_price->toEqual(4321)->selling_price->toEqual(9000);
})->with([
    'new item' => false,
    'edited item' => true,
]);

test('a cost price sent by the browser is ignored while it is hidden', function () {
    $purchasing = purchasingLanePurchasing();

    Livewire::test(PurchasingShow::class, ['record' => $purchasing->id])
        ->call('openAddItem')
        ->set('item.product_id', $this->product->id)
        ->set('item.initial_price', 1)
        ->call('saveItem')
        ->assertHasNoErrors();

    expect($purchasing->stocks()->sole()->initial_price)->toEqual(4321);
});

test('saving a selling price gives the same answer below and above the hidden cost price', function (string $where) {
    $answers = collect([
        100,
        9000,
    ])->map(function (int $price) use ($where) {
        if ($where === 'product') {
            $screen = Livewire::test(ProductForm::class, ['record' => $this->product->id])
                ->set('form.selling_price', $price)
                ->call('save')
                ->assertHasNoErrors();
            expect($this->product->fresh())->selling_price->toEqual($price)->initial_price->toEqual(4321);
        } else {
            $purchasing = purchasingLanePurchasing();
            $screen = Livewire::test(PurchasingShow::class, ['record' => $purchasing->id])
                ->call('openAddItem')
                ->set('item.product_id', $this->product->id)
                ->set('item.selling_price', $price)
                ->call('saveItem')
                ->assertHasNoErrors();
            expect($purchasing->stocks()->sole())->selling_price->toEqual($price)->initial_price->toEqual(4321);
        }

        hiddenCostLaneAssertHidden($screen);

        return $where === 'product'
            ? session('app-toast')
            : collect($screen->effects['dispatches'])->firstWhere('name', 'app-toast')['params'];
    });

    expect(json_encode($answers[0]))->toContain('not compared with the selling price')
        ->and($answers[0])->toBe($answers[1]);
})->with([
    'product',
    'purchasing item',
]);

test('the product figures do not give the hidden cost price away', function () {
    salesLaneSelling([], $this->product)->sellingDetails()->update([
        'price' => 16000,
        'cost' => 8642,
    ]);

    $screen = Livewire::test(ProductShow::class, ['record' => $this->product->id])
        ->assertSeeInOrder([
            'data-test="product-profit"',
            '••••••',
        ], false);

    hiddenCostLaneAssertHidden($screen);
});
