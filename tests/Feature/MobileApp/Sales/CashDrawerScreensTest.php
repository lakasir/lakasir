<?php

use App\Livewire\App\CashDrawers\Index;
use App\Livewire\App\CashDrawers\Show;
use App\Models\Tenants\User;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

test('the cash drawer list renders every shift', function () {
    actingAs(User::firstOrFail());
    $open = salesLaneDrawer();
    $closed = salesLaneDrawer([
        'closed_by' => User::firstOrFail()->id,
        'closed_at' => now(),
        'counted_cash' => 100000,
    ]);

    get(route('app.cash-drawers.index'))
        ->assertOk()
        ->assertSee('data-test="drawer-row-'.$open->id.'"', false)
        ->assertSee('data-test="drawer-row-'.$closed->id.'"', false);
});

test('the still open filter hides closed shifts', function () {
    actingAs(User::firstOrFail());
    $open = salesLaneDrawer();
    $closed = salesLaneDrawer([
        'closed_by' => User::firstOrFail()->id,
        'closed_at' => now(),
    ]);

    Livewire::test(Index::class)
        ->set('filters.open', true)
        ->assertSee('drawer-row-'.$open->id)
        ->assertDontSee('drawer-row-'.$closed->id)
        ->call('clearFilter', 'open')
        ->assertSee('drawer-row-'.$closed->id);
});

test('the cash drawer screens are forbidden without read selling', function () {
    $drawer = salesLaneDrawer();
    actingAs(salesLaneUser());

    get(route('app.cash-drawers.index'))->assertForbidden();
    get(route('app.cash-drawers.show', ['record' => $drawer->id]))->assertForbidden();
});

test('the cash drawer detail shows the summary, movements and paid sales', function () {
    actingAs(User::firstOrFail());
    $drawer = salesLaneDrawer();
    $drawer->movements()->create([
        'type' => 'out',
        'amount' => 5000,
        'reason' => 'Parkir motor',
        'created_by' => User::firstOrFail()->id,
    ]);
    $paid = salesLaneSelling(['code' => 'SELLDRAWER1']);
    $paid->forceFill(['cash_drawer_id' => $drawer->id])->save();
    $unpaid = salesLaneSelling([
        'code' => 'SELLDRAWER2',
        'is_paid' => false,
    ]);
    $unpaid->forceFill(['cash_drawer_id' => $drawer->id])->save();

    get(route('app.cash-drawers.show', ['record' => $drawer->id]))
        ->assertOk()
        ->assertSee('data-test="drawer-summary"', false)
        ->assertSee('data-test="drawer-expected-cash"', false);

    Livewire::test(Show::class, ['record' => $drawer->id])
        ->set('tab', 'movements')
        ->assertSee('Parkir motor')
        ->set('movementSearch', 'galon')
        ->assertDontSee('Parkir motor')
        ->set('tab', 'sellings')
        ->assertSee('SELLDRAWER1')
        ->assertDontSee('SELLDRAWER2')
        ->call('loadMoreSellings')
        ->assertSet('sellingLimit', 40);
});
