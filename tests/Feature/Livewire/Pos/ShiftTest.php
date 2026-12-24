<?php

use App\Models\Company;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Models\Tenants\User;
use App\Services\Tenants\SellingService;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\PermissionRegistrar;
use Tests\RefreshDatabaseWithTenant;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

function shiftEnable(bool $enabled = true): void
{
    Setting::set('cash_drawer_enabled', $enabled);
    Cache::clear();
}

/** A user with only the given permissions, attached to the current company. */
function shiftCashier(array $permissions): User
{
    $user = User::factory()->create();
    $user->companies()->attach(Company::currentId());
    $user->givePermissionTo($permissions);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Cache::clear();

    return $user;
}

test('the gate shows when drawers are enabled and none is open', function () {
    shiftEnable();
    posActingAs();

    $page = posPage()
        ->assertSee(__('Start a shift'))
        ->assertSee(__('Open shift'));

    expect($page->instance()->needsShift())->toBeTrue()
        ->and($page->instance()->canCloseShift())->toBeFalse();
});

test('no gate when drawers are disabled', function () {
    shiftEnable(false);
    posActingAs();

    $page = posPage()->assertDontSee(__('Start a shift'));

    expect($page->instance()->needsShift())->toBeFalse();
});

test('no gate when a drawer is open, and the menu offers close shift', function () {
    shiftEnable();
    $user = posActingAs();
    CashDrawer::create(['cash' => 50000, 'opened_by' => $user->id]);

    $page = posPage()->assertDontSee(__('Start a shift'));

    expect($page->instance()->needsShift())->toBeFalse()
        ->and($page->instance()->canCloseShift())->toBeTrue()
        ->and($page->instance()->shiftOpenedLabel())->toStartWith(__('Shift opened :time', ['time' => '']));
});

test('the opening cash takes keyboard input and Enter opens the shift', function () {
    shiftEnable();
    posActingAs();

    $html = posPage()
        ->assertSeeHtml('@keydown.window.capture="keyboard($event)"')
        ->assertSeeHtml('x-on:pos-keypad-enter="$refs.openShiftSubmit.click()"')
        ->assertSeeHtml('x-ref="openShiftSubmit"')
        ->html();

    expect($html)->toMatch('/<div tabindex="0"[^>]*data-test="pos-opening-cash"/');
});

test('opening a shift creates the drawer and lifts the gate', function () {
    shiftEnable();
    $user = posActingAs();

    $page = posPage()
        ->call('openShift', '150000')
        ->assertDispatched('pos-toast', type: 'success')
        ->assertDontSee(__('Start a shift'));

    $drawer = CashDrawer::sole();
    expect((float) $drawer->cash)->toBe(150000.0)
        ->and($drawer->opened_by)->toBe($user->id)
        ->and($page->instance()->needsShift())->toBeFalse()
        ->and($page->get('shiftDrawerId'))->toBe($drawer->id);
});

test('opening cash may be zero', function () {
    shiftEnable();
    posActingAs();

    posPage()->call('openShift', '');

    expect((float) CashDrawer::sole()->cash)->toBe(0.0);
});

test('opening a shift without the open permission is forbidden', function () {
    shiftEnable();
    posActingAs(shiftCashier(['create selling']));

    posPage()
        ->assertSee(__('The shift is closed. Ask a supervisor to open it, then refresh.'))
        ->assertDontSee(__('Open shift'))
        ->call('openShift', 100000)
        ->assertForbidden();

    expect(CashDrawer::count())->toBe(0);
});

test('opening when someone already opened the shift keeps one drawer and says so', function () {
    shiftEnable();
    $user = posActingAs();

    $page = posPage();
    CashDrawer::create(['cash' => 50000, 'opened_by' => $user->id]);

    $page->call('openShift', 100000)
        ->assertDispatched('pos-toast', message: __('Someone already opened the shift'), type: 'info');

    expect(CashDrawer::count())->toBe(1)
        ->and((float) CashDrawer::sole()->cash)->toBe(50000.0)
        ->and($page->instance()->needsShift())->toBeFalse();
});

test('closing the shift stores the count and summarises the sales', function () {
    shiftEnable();
    $user = posActingAs();
    $product = posProduct();
    $cash = PaymentMethod::where('name', 'Cash')->first();

    $page = posPage()->call('openShift', 100000);
    $drawer = CashDrawer::sole();

    app(SellingService::class)->checkout([
        'payment_method_id' => $cash->id,
        'payed_money' => 50000,
        'friend_price' => false,
        'products' => [['product_id' => $product->id, 'qty' => 1]],
    ]);

    $page->call('startCloseShift')
        ->call('closeShift', '115000')
        ->assertSee(__('Shift summary'))
        ->assertSee(__('Short'));

    $drawer->refresh();
    expect((float) $drawer->counted_cash)->toBe(115000.0)
        ->and($drawer->closed_by)->toBe($user->id)
        ->and($drawer->closed_at)->not->toBeNull();

    $summary = $page->get('shiftSummary');
    expect($summary['expected_cash'])->toBe(120000.0)
        ->and($summary['difference'])->toBe(-5000.0)
        ->and($summary['sales_count'])->toBe(1)
        ->and($page->get('shiftClosedElsewhere'))->toBeFalse();

    $page->call('finishCloseShift')->assertSee(__('Start a shift'));
    expect($page->instance()->needsShift())->toBeTrue();
});

test('the counted cash takes keyboard input and Enter moves to the confirm step', function () {
    shiftEnable();
    $user = posActingAs();
    CashDrawer::create(['cash' => 50000, 'opened_by' => $user->id]);

    $html = posPage()->call('startCloseShift')
        ->assertSeeHtml('x-on:pos-keypad-enter="$refs.closeShiftSubmit.click()"')
        ->assertSeeHtml('x-ref="closeShiftSubmit"')
        ->html();

    expect($html)->toMatch('/<div tabindex="0"[^>]*data-test="pos-counted-cash"/');
});

test('the cash movement amount takes the keypad, Enter saves, and cents can be typed', function () {
    shiftEnable();
    $user = posActingAs();
    CashDrawer::create(['cash' => 50000, 'opened_by' => $user->id]);

    posPage()
        ->assertSeeHtml('x-on:pos-keypad-enter="$refs.movementSubmit.click()"')
        ->assertSeeHtml('x-ref="movementSubmit"')
        ->assertSeeHtml('data-key="."');
});

test('closing a shift someone else closed shows their summary with a note', function () {
    shiftEnable();
    $user = posActingAs();
    $drawer = CashDrawer::create(['cash' => 50000, 'opened_by' => $user->id]);

    $page = posPage()->call('startCloseShift');
    $drawer->update(['closed_by' => $user->id, 'closed_at' => now(), 'counted_cash' => 50000]);

    $page->call('closeShift', 10)
        ->assertSee(__('This shift was already closed by someone else.'));

    expect((float) $drawer->fresh()->counted_cash)->toBe(50000.0)
        ->and($page->get('shiftSummary.id'))->toBe($drawer->id)
        ->and($page->get('shiftSummary.difference'))->toBe(0.0);
});

test('a cashier without the close permission cannot close the shift', function () {
    shiftEnable();
    $user = posActingAs(shiftCashier(['create selling', 'open cash drawer']));
    $drawer = CashDrawer::create(['cash' => 50000, 'opened_by' => $user->id]);

    $page = posPage();
    expect($page->instance()->canCloseShift())->toBeFalse();

    $page->call('closeShift', 50000)->assertForbidden();
    expect($drawer->fresh()->closed_by)->toBeNull();
});

test('the shift report prints the shop name and the difference', function () {
    shiftEnable();
    $user = posActingAs();
    $drawer = CashDrawer::create([
        'cash' => 50000,
        'opened_by' => $user->id,
        'closed_by' => $user->id,
        'closed_at' => now(),
        'counted_cash' => 52000,
    ]);

    $page = posPage();
    $page->call('printShiftReport', $drawer->id)
        ->assertDispatched('pos-print')
        ->assertSee(__('Shift report'))
        ->assertSee($page->instance()->shopName())
        ->assertSee('+'.price_format(2000));
});

test('the shift report separates non-cash money from the till and says where it goes', function () {
    shiftEnable();
    $user = posActingAs();
    $drawer = CashDrawer::create([
        'cash' => 50000,
        'opened_by' => $user->id,
        'closed_by' => $user->id,
        'closed_at' => now(),
        'counted_cash' => 50000,
    ]);

    $qris = PaymentMethod::create(['name' => 'QRIS', 'is_qris' => true]);

    $selling = Selling::factory()->create([
        'date' => now(),
        'payment_method_id' => $qris->id,
        'payed_money' => 30000,
        'money_changes' => 0,
        'total_price' => 30000,
        'total_qty' => 1,
        'total_discount_per_item' => 0,
        'discount_price' => 0,
    ]);
    $selling->forceFill(['cash_drawer_id' => $drawer->id, 'is_paid' => true])->save();

    posPage()->call('printShiftReport', $drawer->id)
        ->assertSee(__('Non-cash'))
        ->assertSee(__('Not in the till — the provider settles it to your bank account.'))
        ->assertSee('QRIS (1)');
});
