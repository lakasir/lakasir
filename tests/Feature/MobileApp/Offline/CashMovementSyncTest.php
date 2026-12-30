<?php

use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\CashMovement;
use App\Models\Tenants\Setting;
use App\Services\MobileApp\Offline\OfflineSnapshot;
use App\Services\Tenants\CashDrawerService;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Setting::set('cash_drawer_enabled', true);
});

function offlineLaneMovement(CashDrawer $drawer, array $overrides = []): array
{
    return array_merge([
        'client_reference' => 'cafe0000-0000-4000-8000-000000000001',
        'scope' => OfflineSnapshot::scope(),
        'type' => 'out',
        'amount' => 5000,
        'reason' => 'parking',
        'created_at' => now()->subMinutes(20)->toIso8601String(),
        'shift_id' => $drawer->id,
    ], $overrides);
}

test('a queued cash movement is stored once with its client reference and device time', function () {
    $user = offlineLaneActingAs();
    $drawer = CashDrawer::create([
        'cash' => 50000,
        'opened_by' => $user->id,
        'created_at' => now()->subHour(),
    ]);
    $payload = offlineLaneMovement($drawer);

    $first = postJson(route('app.offline.cash-movements'), $payload)
        ->assertCreated()
        ->assertJsonPath('status', 'synced')
        ->assertJsonPath('movement.type', 'out')
        ->assertJsonPath('movement.shift_id', $drawer->id)
        ->json('movement.id');

    postJson(route('app.offline.cash-movements'), $payload)
        ->assertOk()
        ->assertJsonPath('status', 'duplicate')
        ->assertJsonPath('movement.id', $first);

    $movement = CashMovement::sole();
    expect($movement->client_reference)->toBe($payload['client_reference'])
        ->and($movement->amount)->toBe(5000.0)
        ->and($movement->created_by)->toBe($user->id)
        ->and($movement->created_at->format('Y-m-d H:i'))->toBe(now()->subMinutes(20)->setTimezone(config('app.timezone'))->format('Y-m-d H:i'))
        ->and(app(CashDrawerService::class)->summary($drawer)['expected_cash'])->toBe(45000.0);
});

test('a cash movement of a closed shift is rejected and never moved into the open shift', function () {
    $user = offlineLaneActingAs();
    $closed = CashDrawer::create([
        'cash' => 50000,
        'opened_by' => $user->id,
        'closed_by' => $user->id,
        'closed_at' => now(),
    ]);
    CashDrawer::create([
        'cash' => 10000,
        'opened_by' => $user->id,
    ]);

    postJson(route('app.offline.cash-movements'), offlineLaneMovement($closed))
        ->assertStatus(422)
        ->assertJsonPath('status', 'rejected')
        ->assertJsonPath('message', __('The shift of this cash movement is closed.'));

    expect(CashMovement::count())->toBe(0);
});

test('a movement already stored is a duplicate even after its shift closed', function () {
    $user = offlineLaneActingAs();
    $drawer = CashDrawer::create([
        'cash' => 50000,
        'opened_by' => $user->id,
    ]);
    $payload = offlineLaneMovement($drawer, [
        'type' => 'in',
        'amount' => 20000,
        'reason' => 'change',
    ]);

    postJson(route('app.offline.cash-movements'), $payload)->assertCreated();
    $drawer->update([
        'closed_by' => $user->id,
        'closed_at' => now(),
    ]);

    postJson(route('app.offline.cash-movements'), $payload)->assertOk()->assertJsonPath('status', 'duplicate');
    expect(CashMovement::count())->toBe(1);
});

test('a device time in the future is stored as now and invalid input is rejected', function () {
    $user = offlineLaneActingAs();
    $drawer = CashDrawer::create([
        'cash' => 0,
        'opened_by' => $user->id,
    ]);

    postJson(route('app.offline.cash-movements'), offlineLaneMovement($drawer, ['created_at' => now()->addDay()->toIso8601String()]))->assertCreated();
    expect(CashMovement::sole()->created_at->lessThanOrEqualTo(now()))->toBeTrue();

    postJson(route('app.offline.cash-movements'), offlineLaneMovement($drawer, [
        'client_reference' => 'second',
        'amount' => 0,
        'reason' => '',
    ]))
        ->assertStatus(422);
    expect(CashMovement::count())->toBe(1);
});

test('cash movements need the movement permission', function () {
    $user = offlineLaneActingAs();
    $drawer = CashDrawer::create([
        'cash' => 0,
        'opened_by' => $user->id,
    ]);

    offlineLaneActingAs(offlineLaneUser(['create selling']));

    postJson(route('app.offline.cash-movements'), offlineLaneMovement($drawer))->assertForbidden();
    expect(CashMovement::count())->toBe(0);
});

test('the snapshot carries the shift movements and, for a supervisor, the till with the shift sale references', function () {
    $user = offlineLaneActingAs();
    $drawer = CashDrawer::create([
        'cash' => 50000,
        'opened_by' => $user->id,
    ]);
    postJson(route('app.offline.cash-movements'), offlineLaneMovement($drawer))->assertCreated();

    $shift = app(OfflineSnapshot::class)->shift();

    expect($shift['movements'])->toHaveCount(1)
        ->and($shift['movements'][0]['client_reference'])->toBe('cafe0000-0000-4000-8000-000000000001')
        ->and($shift['till']['opening_cash'])->toBe(50000.0)
        ->and($shift['till']['cash_out'])->toBe(5000.0)
        ->and($shift['till']['sales'])->toBe([]);

    offlineLaneActingAs(offlineLaneUser([
        'create selling',
        'movement cash drawer',
    ]));
    $cashier = app(OfflineSnapshot::class)->shift();

    expect($cashier['movements'])->toHaveCount(1)
        ->and($cashier)->not->toHaveKey('till');
});

test('the cash in / out page is kept by the service worker and renders from local state', function () {
    $user = offlineLaneActingAs();
    CashDrawer::create([
        'cash' => 0,
        'opened_by' => $user->id,
    ]);

    get(route('app.offline.sw'))->assertOk()
        ->assertSee(json_encode(route('app.shift.movement', absolute: false)), false)
        ->assertSee(route('app.offline.cash-movements', absolute: false), false);

    get(route('app.shift.movement'))->assertOk()
        ->assertSee('appCash(', false)
        ->assertSee('data-test="pos-cash-till"', false);
});
