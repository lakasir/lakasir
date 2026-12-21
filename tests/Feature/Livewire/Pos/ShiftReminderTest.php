<?php

use App\Models\Company;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Models\Tenants\User;
use App\Services\ProvisionCompany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\getJson;
use function Pest\Laravel\travel;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

function reminderSetup(?int $hours = 8): User
{
    Setting::set('cash_drawer_enabled', true);
    if ($hours !== null) {
        Setting::set('shift_reminder_hours', $hours);
    }
    $user = posActingAs();
    CashDrawer::create(['cash' => 50000, 'opened_by' => $user->id]);

    return $user;
}

function reminderDue(): bool
{
    return getJson('/member/pos/shift-reminder')->assertOk()->json('due');
}

test('the reminder is not due before the threshold and is due past it', function () {
    reminderSetup(8);

    travel(7)->hours();
    getJson('/member/pos/shift-reminder')
        ->assertOk()
        ->assertJson(['due' => false, 'hours' => 7.0])
        ->assertJsonPath('opened_at', CashDrawer::sole()->created_at->toIso8601String());

    travel(1)->hours();
    expect(reminderDue())->toBeTrue();
});

test('the threshold defaults to 8 hours when the owner never set it', function () {
    reminderSetup(null);

    travel(479)->minutes();
    expect(reminderDue())->toBeFalse();

    travel(1)->minutes();
    expect(reminderDue())->toBeTrue();
});

test('a threshold of 0 turns the reminder off', function () {
    reminderSetup(0);

    travel(30)->hours();

    expect(reminderDue())->toBeFalse()
        ->and(posPage()->instance()->shiftReminderEnabled())->toBeFalse();
    posPage()->assertDontSeeHtml('data-test="pos-shift-reminder"');
});

test('nothing is due with no open drawer or with drawers disabled', function () {
    reminderSetup(1);
    travel(2)->hours();
    expect(reminderDue())->toBeTrue();

    Setting::set('cash_drawer_enabled', false);
    expect(reminderDue())->toBeFalse();

    Setting::set('cash_drawer_enabled', true);
    CashDrawer::query()->update(['closed_by' => User::first()->id, 'closed_at' => now()]);
    getJson('/member/pos/shift-reminder')->assertExactJson(['due' => false, 'opened_at' => null, 'hours' => null]);
});

test('keep open snoozes for the minutes the cashier asked for, counted from now', function () {
    reminderSetup(8);
    travel(8)->hours();
    expect(reminderDue())->toBeTrue();

    posPage()->call('snoozeShiftReminder', 30)->assertNoRedirect();

    $drawer = CashDrawer::sole();
    expect($drawer->reminder_snoozed_until->toDateTimeString())
        ->toBe(now()->addMinutes(30)->toDateTimeString())
        ->and(reminderDue())->toBeFalse();

    travel(29)->minutes();
    expect(reminderDue())->toBeFalse();

    travel(2)->minutes();
    expect(reminderDue())->toBeTrue();
});

test('a snooze requested long after the threshold still lands in the future', function () {
    reminderSetup(8);
    travel(20)->hours();
    expect(reminderDue())->toBeTrue();

    posPage()->call('snoozeShiftReminder', 15);

    expect(reminderDue())->toBeFalse();

    travel(16)->minutes();
    expect(reminderDue())->toBeTrue();
});

test('a snooze is clamped to a sane range', function () {
    reminderSetup(8);
    travel(8)->hours();

    posPage()->call('snoozeShiftReminder', 1);

    expect(CashDrawer::sole()->reminder_snoozed_until->toDateTimeString())
        ->toBe(now()->addMinutes(5)->toDateTimeString());
});

test('another shop\'s long open drawer never makes this shop due', function () {
    reminderSetup(8);
    CashDrawer::query()->update(['closed_by' => User::first()->id, 'closed_at' => now()]);
    $current = Company::getCurrent();

    $owner = User::create(['email' => 'dua@mail.com', 'password' => bcrypt('password')]);
    $other = app(ProvisionCompany::class)->create(['name' => 'Toko Dua', 'owner' => $owner]);
    $other->makeCurrent();
    Setting::set('cash_drawer_enabled', true);
    CashDrawer::create(['cash' => 0, 'opened_by' => $owner->id]);
    $current->makeCurrent();
    Cache::clear();

    travel(20)->hours();

    getJson('/member/pos/shift-reminder')->assertExactJson(['due' => false, 'opened_at' => null, 'hours' => null]);
    expect(CashDrawer::withoutGlobalScopes()->whereNull('closed_by')->where('company_id', $other->id)->exists())->toBeTrue();
});

test('the endpoint reads one cash drawer row and renders nothing', function () {
    reminderSetup(8);
    travel(9)->hours();
    reminderDue();

    DB::enableQueryLog();
    $response = getJson('/member/pos/shift-reminder');
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    $response->assertOk()->assertJson(['due' => true]);
    expect($queries->filter(fn (string $sql) => str_contains($sql, 'cash_drawers')))->toHaveCount(1)
        ->and($response->headers->get('content-type'))->toBe('application/json')
        ->and(strlen($response->getContent()))->toBeLessThan(200);
});

test('checkout still works while the reminder is due', function () {
    reminderSetup(8);
    $product = posProduct();
    travel(9)->hours();
    expect(reminderDue())->toBeTrue();

    $cash = PaymentMethod::where('name', 'Cash')->first();
    posPage()
        ->assertSeeHtml('data-test="pos-shift-reminder"')
        ->call('addProduct', $product->id, 1)
        ->call('startPayment')
        ->call('pay', $cash->id, 50000, null, 20000)
        ->assertSet('paymentStep', 'success');

    expect(Selling::sole()->cash_drawer_id)->toBe(CashDrawer::sole()->id)
        ->and(reminderDue())->toBeTrue();
});

test('the reminder never covers a sheet, and comes back once the sheet closes', function () {
    reminderSetup(8);
    posProduct();
    travel(9)->hours();

    $page = posPage();

    expect($page->html())->toContain('sheet === null');

    $page->call('startPayment')->assertSet('paymentStep', 'choose');
});
