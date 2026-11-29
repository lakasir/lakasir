<?php

use App\Features\PosV2;
use App\Filament\Tenant\Pages\POS;
use App\Models\Company;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\User;
use App\Services\Tenants\SellingService;
use Illuminate\Support\Facades\Cache;
use Laravel\Pennant\Feature;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Spatie\Permission\PermissionRegistrar;
use Tests\RefreshDatabaseWithTenant;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

/** A cashier who can sell but not read other sales. */
function reviewCashier(): User
{
    $user = User::factory()->create();
    $user->companies()->attach(Company::currentId());
    $user->givePermissionTo(['create selling']);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Cache::clear();

    return $user;
}

function reviewSale(User $by): int
{
    posActingAs($by);

    return app(SellingService::class)->checkout([
        'payment_method_id' => PaymentMethod::first()->id,
        'payed_money' => 50000,
        'friend_price' => false,
        'products' => [['product_id' => posProduct()->id, 'qty' => 1]],
    ])->id;
}

test('the page is closed when the PosV2 flag is off, even by URL', function () {
    posActingAs();
    expect(POS::canAccess())->toBeTrue();

    Feature::deactivate(PosV2::class);

    expect(POS::canAccess())->toBeFalse();
});

test('a cashier without read selling cannot print another cashier\'s receipt by id', function () {
    $other = reviewSale(User::first());
    $cashier = reviewCashier();
    $own = reviewSale($cashier);

    posActingAs($cashier);
    $page = posPage();

    $page->call('printReceipt', $other)->assertSet('printSellingId', null);
    expect($page->instance()->escposReceipt($other))->toBeNull();

    $page->call('printReceipt', $own)->assertSet('printSellingId', $own);
    expect($page->instance()->escposReceipt($own))->not->toBeNull();
});

test('stock is checked in the selected price unit, as checkout does', function () {
    posActingAs();
    $product = posProduct(['stock' => 10]);
    $box = $product->priceUnits()->create(['unit' => 'box', 'stock' => 6, 'selling_price' => 100000]);

    $page = posPage()->call('addProduct', $product->id);
    $line = CartItem::sole();

    // 1 box = 6 of 10: fine.
    $page->call('setLinePriceUnit', $line->id, $box->id);
    expect($line->fresh()->price_unit_id)->toBe($box->id);

    // 2 boxes = 12 of 10: refused in the cart, not only at checkout.
    $page->call('setLineQty', $line->id, 2.0)->assertDispatched('pos-toast', message: __('Stock is out'), type: 'danger');
    expect((float) $line->fresh()->qty)->toBe(1.0);
});

test('switching to a bigger price unit is refused when the stock cannot cover it', function () {
    posActingAs();
    $product = posProduct(['stock' => 10]);
    $box = $product->priceUnits()->create(['unit' => 'box', 'stock' => 6, 'selling_price' => 100000]);

    $page = posPage()->call('addProduct', $product->id, 2.0);
    $line = CartItem::sole();

    $page->call('setLinePriceUnit', $line->id, $box->id);
    expect($line->fresh()->price_unit_id)->toBeNull();
});

test('quantities below 1 are refused in the cart, since checkout needs at least 1', function () {
    posActingAs();
    $product = posProduct();

    $page = posPage()->call('addProduct', $product->id);
    $line = CartItem::sole();

    $page->call('setLineQty', $line->id, 0.5)
        ->assertDispatched('pos-toast', message: __('Quantity must be at least 1'), type: 'danger');
    expect((float) $line->fresh()->qty)->toBe(1.0);

    $page->call('setLineQty', $line->id, 1.5);
    expect((float) $line->fresh()->qty)->toBe(1.5);
});

test('a cashier without close cash drawer cannot read or print a shift report', function () {
    $drawer = CashDrawer::create(['cash' => 123456, 'opened_by' => User::first()->id]);
    $cashier = reviewCashier();

    posActingAs($cashier);
    $page = posPage();

    expect($page->instance()->shiftReport($drawer->id))->toBeNull()
        ->and($page->instance()->escposShiftReport($drawer->id))->toBeNull();

    $page->call('printShiftReport', $drawer->id)
        ->assertSet('printCashDrawerId', null)
        ->assertDispatched('pos-toast', message: __("Couldn't load the shift report"), type: 'danger')
        ->assertDontSee(__('Shift report'));

    expect(fn () => $page->set('printCashDrawerId', $drawer->id))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});
