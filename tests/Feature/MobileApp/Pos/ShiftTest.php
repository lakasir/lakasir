<?php

use App\Livewire\App\Pos\Catalog;
use App\Livewire\App\Shift\Close;
use App\Livewire\App\Shift\Movement;
use App\Livewire\App\Shift\Open;
use App\Livewire\App\Shift\Report;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\Setting;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Setting::set('cash_drawer_enabled', true);
});

test('the gate opens a shift with the starting cash', function () {
    posLaneActingAs();

    get(route('app.shift.open'))->assertOk()->assertSee('data-test="pos-open-shift"', false);

    Livewire::test(Open::class)->call('openShift', '150000')->assertRedirect(route('app.pos'));

    expect((float) CashDrawer::lastOpened()->sole()->cash)->toBe(150000.0);
});

test('a cashier without open cash drawer sees the ask-a-supervisor gate and cannot open', function () {
    posLaneActingAs(posLaneUser(['create selling']));

    get(route('app.shift.open'))->assertOk()->assertSee('data-test="pos-shift-ask-supervisor"', false);

    Livewire::test(Open::class)->call('openShift', '1000')->assertForbidden();
    expect(CashDrawer::count())->toBe(0);
});

test('the cash in / out page needs an open shift', function () {
    $user = posLaneActingAs();

    Livewire::test(Movement::class)->assertRedirect(route('app.pos'));

    CashDrawer::create([
        'cash' => 50000,
        'opened_by' => $user->id,
    ]);
    get(route('app.shift.movement'))->assertOk()->assertSee('data-test="pos-cash-movement"', false);
});

test('the cash in / out page needs the movement permission', function () {
    $user = posLaneActingAs();
    CashDrawer::create([
        'cash' => 50000,
        'opened_by' => $user->id,
    ]);

    posLaneActingAs(posLaneUser(['create selling'], 'nomove@toko.test'));
    get(route('app.shift.movement'))->assertForbidden();
});

test('the shift is closed with the counted cash and the summary is shown', function () {
    $user = posLaneActingAs();
    $drawer = CashDrawer::create([
        'cash' => 50000,
        'opened_by' => $user->id,
    ]);

    get(route('app.shift.close'))->assertOk();

    $page = Livewire::test(Close::class)->call('closeShift', '48000');

    expect($page->get('summary.difference'))->toEqual(-2000)
        ->and($drawer->fresh()->closed_by)->toBe($user->id);

    $page->assertSee(__('Short'))->call('printShiftReport', $drawer->id)->assertSet('printCashDrawerId', $drawer->id);

    Livewire::test(Catalog::class)->assertRedirect(route('app.shift.open'));
});

test('close and report need close cash drawer', function () {
    posLaneActingAs(posLaneUser(['create selling']));

    get(route('app.shift.close'))->assertForbidden();
    get(route('app.shift.report'))->assertForbidden();
});

test('the shift report shows a drawer summary with escpos rows', function () {
    $user = posLaneActingAs();
    $drawer = CashDrawer::create([
        'cash' => 50000,
        'opened_by' => $user->id,
    ]);

    get(route('app.shift.report', ['record' => $drawer->id]))->assertOk()->assertSee('data-test="pos-shift-summary"', false);

    expect(Livewire::test(Report::class)->instance()->escposShiftReport($drawer->id))->toBeArray();
});

test('the reminder endpoint answers and the snooze is stored', function () {
    $user = posLaneActingAs();
    Setting::set('shift_reminder_hours', 1);
    $drawer = CashDrawer::create([
        'cash' => 0,
        'opened_by' => $user->id,
    ]);
    $drawer->forceFill(['created_at' => now()->subHours(3)])->save();

    getJson(route('app.shift.reminder'))->assertOk()->assertJson(['due' => true]);

    Livewire::test(Catalog::class)->call('snoozeShiftReminder', 30);

    expect($drawer->fresh()->reminder_snoozed_until)->not->toBeNull();
    getJson(route('app.shift.reminder'))->assertJson(['due' => false]);
});
