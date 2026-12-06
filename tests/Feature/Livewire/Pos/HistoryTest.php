<?php

use App\Models\Company;
use App\Models\Tenants\About;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Models\Tenants\User;
use App\Services\Tenants\SellingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\RefreshDatabaseWithTenant;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

/** A paid sale of one product line through the real checkout, then optional raw column overrides. */
function historySale(array $overrides = [], ?string $note = null): Selling
{
    $product = posProduct();
    $selling = app(SellingService::class)->checkout([
        'payment_method_id' => PaymentMethod::first()->id,
        'friend_price' => false,
        'payed_money' => 50000,
        'products' => [array_filter([
            'product_id' => $product->id,
            'qty' => 2,
            'note' => $note,
        ])],
    ]);

    if ($overrides) {
        DB::table('sellings')->where('id', $selling->id)->update($overrides);
    }

    return $selling->fresh();
}

function historyCodes($page): array
{
    return $page->instance()->historyList['items']->pluck('code')->all();
}

/** A cashier of the current company holding only the named permissions. */
function historyCashier(array $permissions): User
{
    $user = User::factory()->create();
    $user->companies()->syncWithoutDetaching([Company::currentId() => ['is_owner' => false]]);

    foreach ($permissions as $name) {
        $user->givePermissionTo(Permission::where('name', $name)->where('guard_name', 'web')->first());
    }

    return $user->fresh();
}

test('the default window is today when no drawer is open', function () {
    posActingAs();
    $today = historySale();
    $yesterday = historySale(['date' => now()->subDay()->format('Y-m-d H:i:s')]);

    $page = posPage()->call('openHistory')
        ->assertSet('historyRange', 'today')
        ->assertSet('historyOpen', true);

    expect(historyCodes($page))->toBe([$today->code]);
});

test('the default window is this shift when a drawer is open, with only its sales', function () {
    Setting::set('cash_drawer_enabled', true);
    Cache::clear();
    $user = posActingAs();
    $old = CashDrawer::create(['opened_by' => $user->id, 'cash' => 0, 'closed_by' => $user->id, 'closed_at' => now()]);
    $drawer = CashDrawer::create(['opened_by' => $user->id, 'cash' => 100000]);

    $inShift = historySale();
    $otherShift = historySale(['cash_drawer_id' => $old->id]);

    expect($inShift->cash_drawer_id)->toBe($drawer->id);

    $page = posPage()->call('openHistory')->assertSet('historyRange', 'shift');

    expect(historyCodes($page))->toBe([$inShift->code])
        ->and(historyCodes($page->call('setHistoryRange', 'today')))->toContain($otherShift->code);
});

test('the history lists every cashier\'s sale', function () {
    posActingAs();
    $mine = historySale();
    $other = User::factory()->create();
    $theirs = historySale(['user_id' => $other->id]);

    expect(historyCodes(posPage()->call('openHistory')))->toContain($mine->code, $theirs->code);
});

test('picking a date lists that day', function () {
    posActingAs();
    historySale();
    $day = Carbon::parse('2026-03-14 10:00:00');
    $old = historySale(['date' => $day->format('Y-m-d H:i:s')]);

    $page = posPage()->call('openHistory')->call('setHistoryRange', 'date', '2026-03-14')
        ->assertSet('historyRange', 'date')
        ->assertSet('historyDate', '2026-03-14');

    expect(historyCodes($page))->toBe([$old->code]);
});

test('unpaid sales are hidden', function () {
    posActingAs();
    $paid = historySale();
    historySale(['is_paid' => false]);

    expect(historyCodes(posPage()->call('openHistory')))->toBe([$paid->code]);
});

test('the list loads 20 more on scroll', function () {
    posActingAs();
    $sale = historySale();
    $user = auth()->id();
    // 24 more paid rows cloned from a real one (cheaper than 24 checkouts).
    $row = (array) DB::table('sellings')->where('id', $sale->id)->first();
    foreach (range(1, 24) as $i) {
        DB::table('sellings')->insert(array_merge($row, ['id' => null, 'code' => 'HIST'.$i, 'user_id' => $user]));
    }

    $page = posPage()->call('openHistory');
    expect($page->instance()->historyList['items'])->toHaveCount(20)
        ->and($page->instance()->historyList['hasMore'])->toBeTrue();

    $page->call('loadMoreHistory');
    expect($page->instance()->historyList['items'])->toHaveCount(25)
        ->and($page->instance()->historyList['hasMore'])->toBeFalse();
});

test('selecting a sale renders its receipt', function () {
    posActingAs();
    About::first()?->update(['shop_name' => 'Toko Maju Jaya']) ?? About::create(['shop_name' => 'Toko Maju Jaya']);
    $sale = historySale(note: 'less sugar please');

    posPage()->call('openHistory')
        ->call('selectHistorySale', $sale->id)
        ->assertSet('historySelectedId', $sale->id)
        ->assertSee('Toko Maju Jaya')
        ->assertSee($sale->code)
        ->assertSee('less sugar please')
        ->assertSee(price_format((float) $sale->grand_total_price))
        ->assertSee(__('Reprint'));
});

test('printReceipt renders the receipt in the print area', function () {
    posActingAs();
    $sale = historySale(note: 'extra spicy');

    posPage()
        ->assertDontSee('extra spicy')
        ->call('printReceipt', $sale->id)
        ->assertSet('printSellingId', $sale->id)
        ->assertDispatched('pos-print')
        ->assertSeeHtml('data-test="pos-receipt-print"')
        ->assertSee('extra spicy')
        ->assertSee($sale->code);
});

test('a cashier without read selling sees every sale and opens any receipt', function () {
    posActingAs();
    $adminSale = historySale();

    $cashier = historyCashier(['create selling']);
    posActingAs($cashier);
    $mySale = historySale();

    $page = posPage()->assertSee('Sales history')->assertDontSee('Only my sales')
        ->call('openHistory')->assertOk();

    expect(historyCodes($page))->toContain($mySale->code, $adminSale->code);

    $selected = posPage()->call('openHistory')->call('selectHistorySale', $adminSale->id);
    expect($selected->instance()->historySelected?->id)->toBe($adminSale->id);
});
