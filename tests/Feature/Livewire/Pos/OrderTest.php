<?php

use App\Features\Discount;
use App\Features\Member as MemberFeature;
use App\Features\Voucher as VoucherFeature;
use App\Models\Company;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\Member;
use App\Models\Tenants\Table;
use App\Models\Tenants\User;
use App\Models\Tenants\Voucher;
use Illuminate\Support\Facades\Cache;
use Laravel\Pennant\Feature;
use Spatie\Permission\PermissionRegistrar;
use Tests\RefreshDatabaseWithTenant;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

test('an accepted voucher is set on the order, clears the manual discount and discounts the totals', function () {
    Feature::activate(Discount::class);
    Feature::activate(VoucherFeature::class);
    posActingAs();
    $product = posProduct();
    Voucher::factory()->create(['code' => 'HEMAT', 'nominal' => 2000, 'minimal_buying' => 20000]);

    $page = posPage()
        ->call('addProduct', $product->id, 2)
        ->call('applyOrderDiscount', 5000)
        ->call('applyVoucher', 'HEMAT')
        ->assertReturned(true)
        ->assertSet('order.voucher', 'HEMAT')
        ->assertSet('order.discount_price', 0)
        ->assertSet('orderVoucherError', null);

    expect($page->instance()->totals['voucher_applied'])->toBeTrue()
        ->and((float) $page->instance()->totals['discount_price'])->toBe(2000.0)
        ->and((float) $page->instance()->totals['amount_due'])->toBe(38000.0)
        ->and($page->instance()->orderIssues())->toBe([]);
});

test('the voucher sheet offers the vouchers the cart can use today', function () {
    Feature::activate(VoucherFeature::class);
    posActingAs();
    $product = posProduct();
    Voucher::factory()->create(['code' => 'OK', 'minimal_buying' => 20000]);
    Voucher::factory()->create(['code' => 'TOOBIG', 'minimal_buying' => 100000]);
    Voucher::factory()->create(['code' => 'GONE', 'kuota' => 0]);
    Voucher::factory()->create(['code' => 'OLD', 'start_date' => now()->subDays(10), 'expired' => now()->subDay()]);

    $page = posPage()->call('addProduct', $product->id, 2);

    expect($page->instance()->availableVouchers->pluck('code')->all())->toBe(['OK']);
});

test('a refused voucher shows the service reason and is not set', function () {
    Feature::activate(VoucherFeature::class);
    posActingAs();
    $product = posProduct();
    Voucher::factory()->create(['code' => 'BIG', 'minimal_buying' => 100000]);

    posPage()
        ->call('addProduct', $product->id)
        ->call('applyVoucher', 'BIG')
        ->assertReturned(false)
        ->assertSet('order.voucher', null)
        ->assertSet('orderVoucherError', __('Voucher needs a minimum purchase of :amount.', [
            'amount' => price_format(100000),
        ]))
        ->call('applyVoucher', 'NOPE')
        ->assertSet('orderVoucherError', __('Voucher not found.'))
        ->assertSet('order.voucher', null);
});

test('a voucher that stops applying after a cart change is reported by orderIssues', function () {
    Feature::activate(VoucherFeature::class);
    $user = posActingAs();
    $product = posProduct();
    Voucher::factory()->create(['code' => 'MIN40', 'minimal_buying' => 40000]);

    $page = posPage()
        ->call('addProduct', $product->id, 2)
        ->call('applyVoucher', 'MIN40')
        ->assertSet('order.voucher', 'MIN40');

    $line = CartItem::where('user_id', $user->id)->sole();
    $page->call('decrementLine', $line->id)
        ->assertSet('order.voucher', 'MIN40');

    expect($page->instance()->orderIssues())->toHaveKey('voucher')
        ->and($page->instance()->orderIssues()['voucher'])->toBe(__('Voucher needs a minimum purchase of :amount.', [
            'amount' => price_format(40000),
        ]));
});

test('a manual discount clears the voucher', function () {
    Feature::activate(Discount::class);
    Feature::activate(VoucherFeature::class);
    posActingAs();
    $product = posProduct();
    Voucher::factory()->create(['code' => 'HEMAT', 'minimal_buying' => 0]);

    $page = posPage()
        ->call('addProduct', $product->id)
        ->call('applyVoucher', 'HEMAT')
        ->assertSet('order.voucher', 'HEMAT')
        ->call('applyOrderDiscount', '3000')
        ->assertSet('order.voucher', null)
        ->assertSet('order.discount_price', 3000.0);

    expect((float) $page->instance()->totals['amount_due'])->toBe(17000.0);
});

test('a friend price needs the use friend price permission', function () {
    $cashier = User::factory()->create();
    $cashier->companies()->attach(Company::currentId());
    $cashier->givePermissionTo(['create selling']);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Cache::clear();
    posActingAs($cashier);
    $product = posProduct();

    posPage()
        ->call('addProduct', $product->id)
        ->call('applyCustomTotal', 15000, 'regular')
        ->assertReturned(false)
        ->assertDispatched('pos-toast')
        ->assertSet('order.friend_price', false)
        ->assertSet('order.custom_total', null);
});

test('a friend price above the normal total or at 0 is refused, a valid one sets the amount due', function () {
    posActingAs();
    $product = posProduct(['initial_price' => 0]);

    $page = posPage()
        ->call('addProduct', $product->id)
        ->call('applyCustomTotal', 25000, 'regular')
        ->assertHasErrors('custom_total')
        ->assertSet('order.friend_price', false)
        ->call('applyCustomTotal', 0, 'regular')
        ->assertHasErrors('custom_total')
        ->assertSet('order.friend_price', false)
        ->call('applyCustomTotal', 15000, '')
        ->assertHasErrors('friend_reason')
        ->assertSet('order.friend_price', false)
        ->call('applyCustomTotal', 15000, 'regular')
        ->assertHasNoErrors()
        ->assertSet('order.friend_price', true)
        ->assertSet('order.custom_total', 15000.0)
        ->assertSet('order.friend_reason', 'regular');

    expect((float) $page->instance()->totals['amount_due'])->toBe(15000.0)
        ->and((float) $page->instance()->totals['normal_amount_due'])->toBe(20000.0)
        ->and($page->instance()->orderIssues())->toBe([]);

    $page->call('clearCustomTotal')->assertSet('order.friend_price', false);
    expect((float) $page->instance()->totals['amount_due'])->toBe(20000.0);
});

test('the member sheet searches by name, email or code and attaches the member', function () {
    Feature::activate(MemberFeature::class);
    posActingAs();
    $budi = Member::factory()->create(['name' => 'Budi Santoso', 'code' => 'CUS0001', 'email' => 'budi@example.com']);
    Member::factory()->create(['name' => 'Siti', 'code' => 'CUS0002', 'email' => 'siti@example.com']);

    $product = posProduct();

    $page = posPage()
        ->call('addProduct', $product->id)
        ->set('memberSearch', 'budi');
    expect($page->instance()->memberResults->pluck('id')->all())->toBe([$budi->id]);

    $page->set('memberSearch', 'CUS0002');
    expect($page->instance()->memberResults->pluck('name')->all())->toBe(['Siti']);

    $page->call('selectMember', $budi->id)
        ->assertSet('order.member_id', $budi->id)
        ->assertDispatched('pos-close-sheet')
        ->assertSee('Budi Santoso');

    $page->call('clearMember')->assertSet('order.member_id', null);
});

test('orderIssues reports a line discount over the line price and discounts over the subtotal', function () {
    Feature::activate(Discount::class);
    $user = posActingAs();
    $product = posProduct();

    $page = posPage()->call('addProduct', $product->id);
    $line = CartItem::where('user_id', $user->id)->sole();

    $page->call('updateLine', $line->id, 25000, null);
    expect($page->instance()->orderIssues())->toHaveKey('lines.'.$line->id)
        ->toHaveKey('discount_price');

    $page->call('updateLine', $line->id, 5000, null)
        ->call('applyOrderDiscount', 16000);
    $issues = $page->instance()->orderIssues();
    expect($issues)->not->toHaveKey('lines.'.$line->id)
        ->and($issues['discount_price'])->toBe(__('The discount cannot be more than the subtotal.'));

    $page->call('applyOrderDiscount', 15000);
    expect($page->instance()->orderIssues())->toBe([]);
});

test('picking a table sets order.table_id', function () {
    posActingAs();
    $table = Table::create(['number' => 'A1']);

    posPage()
        ->assertSee('A1')
        ->call('selectTable', $table->id)
        ->assertSet('order.table_id', $table->id)
        ->call('selectTable', null)
        ->assertSet('order.table_id', null);
});

test('the line editor saves qty, discount and note', function () {
    Feature::activate(Discount::class);
    $user = posActingAs();
    $product = posProduct();

    $page = posPage()->call('addProduct', $product->id);
    $line = CartItem::where('user_id', $user->id)->sole();

    $page->call('saveLine', $line->id, 3, 1500, ' less ice ', null)
        ->assertDispatched('pos-close-sheet');

    $line->refresh();
    expect((float) $line->qty)->toBe(3.0)
        ->and((float) $line->discount_price)->toBe(1500.0)
        ->and($line->note)->toBe('less ice')
        ->and((float) $page->instance()->totals['amount_due'])->toBe(58500.0);

    $page->call('saveLine', $line->id, 0, 0, null, null);
    expect(CartItem::where('user_id', $user->id)->count())->toBe(0);
});

test('the cart pane renders lines, rows and the summary', function () {
    Feature::activate(Discount::class);
    posActingAs();
    $product = posProduct(['name' => 'Kopi Susu']);

    posPage()
        ->assertSee(__('No items yet'))
        ->call('addProduct', $product->id, 2)
        ->assertSee('Kopi Susu')
        ->assertSee(__('Order details'))
        ->assertSee(price_format(40000));
});
