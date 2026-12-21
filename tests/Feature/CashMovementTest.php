<?php

use App\Enums\CashMovementType;
use App\Filament\Tenant\Pages\Cashier;
use App\Filament\Tenant\Resources\CashDrawerResource\Pages\ViewCashDrawer;
use App\Filament\Tenant\Resources\CashDrawerResource\RelationManagers\MovementsRelationManager;
use App\Models\Company;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\CashMovement;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Models\Tenants\User;
use App\Services\Tenants\CashDrawerService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

require_once __DIR__.'/Livewire/Pos/helpers.php';

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Setting::set('cash_drawer_enabled', true);
    Cache::clear();
    $this->user = User::first();
    actingAs($this->user);
    $this->drawer = CashDrawer::create(['cash' => 100000, 'opened_by' => $this->user->id]);
    $this->service = app(CashDrawerService::class);
});

function cashSale(CashDrawer $drawer, float $received): void
{
    Selling::factory()->create([
        'payment_method_id' => PaymentMethod::where('name', 'Cash')->first()->id,
        'cash_drawer_id' => $drawer->id,
        'payed_money' => $received,
        'money_changes' => 0,
        'total_price' => $received,
        'total_qty' => 1,
        'is_paid' => true,
    ]);
}

test('expected cash adds cash in and subtracts cash out', function () {
    cashSale($this->drawer, 20000);

    $this->service->recordMovement($this->drawer, ['type' => 'in', 'amount' => 50000, 'reason' => 'Change top-up']);
    $this->service->recordMovement($this->drawer, ['type' => 'out', 'amount' => 5000, 'reason' => 'Parking']);
    $this->drawer->update(['closed_by' => $this->user->id, 'closed_at' => now(), 'counted_cash' => 160000]);

    $summary = $this->service->summary($this->drawer->fresh());

    expect($summary['opening_cash'])->toBe(100000.0)
        ->and($summary['cash_sales'])->toBe(20000.0)
        ->and($summary['cash_in'])->toBe(50000.0)
        ->and($summary['cash_out'])->toBe(5000.0)
        ->and($summary['expected_cash'])->toBe(165000.0)
        ->and($summary['difference'])->toBe(-5000.0)
        ->and(collect($summary['movements'])->pluck('reason')->all())->toBe(['Change top-up', 'Parking'])
        ->and($summary['movements'][1]['type'])->toBe('out')
        ->and($summary['movements'][1]['created_by']['id'])->toBe($this->user->id);
});

test('without movements expected, counted cash and difference are unchanged', function () {
    cashSale($this->drawer, 20000);
    $this->drawer->update(['closed_by' => $this->user->id, 'closed_at' => now(), 'counted_cash' => 118000]);

    $summary = $this->service->summary($this->drawer->fresh());

    expect($summary['expected_cash'])->toBe(120000.0)
        ->and($summary['counted_cash'])->toBe(118000.0)
        ->and($summary['difference'])->toBe(-2000.0)
        ->and($summary['cash_in'])->toBe(0.0)
        ->and($summary['cash_out'])->toBe(0.0)
        ->and($summary['movements'])->toBe([]);
});

test('a movement with a blank reason is rejected', function (string $reason) {
    expect(fn () => $this->service->recordMovement($this->drawer, ['type' => 'out', 'amount' => 5000, 'reason' => $reason]))
        ->toThrow(ValidationException::class);

    actingAs($this->user)
        ->postJson('/api/transaction/cash-drawer/movement', ['type' => 'out', 'amount' => 5000, 'reason' => $reason])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('reason');

    expect(CashMovement::count())->toBe(0);
})->with(['empty' => '', 'spaces' => '   ']);

test('a movement on a closed drawer is rejected', function () {
    $this->drawer->update(['closed_by' => $this->user->id, 'closed_at' => now(), 'counted_cash' => 100000]);

    expect(fn () => $this->service->recordMovement($this->drawer, ['type' => 'in', 'amount' => 5000, 'reason' => 'Late top-up']))
        ->toThrow(ValidationException::class);

    actingAs($this->user)
        ->postJson('/api/transaction/cash-drawer/movement', ['type' => 'in', 'amount' => 5000, 'reason' => 'Late top-up'])
        ->assertUnprocessable();

    expect(CashMovement::count())->toBe(0);
});

test('a movement is scoped to the current company', function () {
    $mine = Company::firstOrFail();
    $other = Company::create(['name' => 'Toko Lain'])->makeCurrent();
    $theirDrawer = CashDrawer::create(['cash' => 0, 'opened_by' => $this->user->id]);

    expect(fn () => $this->service->recordMovement($this->drawer, ['type' => 'out', 'amount' => 5000, 'reason' => 'Parking']))
        ->toThrow(ValidationException::class);

    $movement = $this->service->recordMovement($theirDrawer, ['type' => 'out', 'amount' => 5000, 'reason' => 'Parking']);
    expect($movement->company_id)->toBe($other->id);

    $mine->makeCurrent();

    expect(CashMovement::count())->toBe(0)
        ->and($this->drawer->movements()->count())->toBe(0)
        ->and($this->service->summary($this->drawer)['cash_out'])->toBe(0.0);
});

test('the api records a movement on the open drawer and the summary lists it', function () {
    actingAs($this->user)
        ->postJson('/api/transaction/cash-drawer/movement', ['type' => 'out', 'amount' => 8000, 'reason' => 'Gallon of water'])
        ->assertOk();

    $movement = CashMovement::sole();
    expect($movement->type)->toBe(CashMovementType::Out)
        ->and($movement->amount)->toBe(8000.0)
        ->and($movement->cash_drawer_id)->toBe($this->drawer->id)
        ->and($movement->created_by)->toBe($this->user->id);

    actingAs($this->user)->getJson('/api/transaction/cash-drawer/summary')
        ->assertOk()
        ->assertJsonPath('data.cash_out', 8000)
        ->assertJsonPath('data.expected_cash', 92000)
        ->assertJsonPath('data.movements.0.reason', 'Gallon of water');
});

test('the pos records a movement from the open shift and refuses a blank reason', function () {
    posActingAs($this->user);

    $page = posPage();
    expect($page->instance()->canMoveCash())->toBeTrue();

    $page->call('recordCashMovement', 'out', '5000', ' ')
        ->assertReturned(false)
        ->assertDispatched('pos-toast', type: 'danger');
    expect(CashMovement::count())->toBe(0);

    $page->call('recordCashMovement', 'out', '5000', 'Parking')->assertReturned(true);
    expect(CashMovement::sole()->reason)->toBe('Parking');
});

test('the pos refuses a movement without the movement permission', function () {
    $cashier = User::factory()->create();
    $cashier->companies()->attach(Company::currentId());
    $cashier->givePermissionTo(['create selling', 'open cash drawer']);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    posActingAs($cashier);

    $page = posPage();
    expect($page->instance()->canMoveCash())->toBeFalse();

    $page->call('recordCashMovement', 'out', '5000', 'Parking')->assertForbidden();
    expect(CashMovement::count())->toBe(0);
});

test('the cashier page records a movement and folds it into the summary', function () {
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    Livewire::test(Cashier::class)
        ->set('cashMovement', ['type' => 'in', 'amount' => 25000, 'reason' => ''])
        ->call('recordCashMovement')
        ->assertNotified()
        ->assertSet('cashDrawerSummary.cash_in', 0.0)
        ->set('cashMovement.reason', 'Change top-up')
        ->call('recordCashMovement')
        ->assertSet('cashDrawerSummary.cash_in', 25000.0)
        ->assertSet('cashDrawerSummary.expected_cash', 125000.0)
        ->assertSet('cashMovement.reason', '');

    expect(CashMovement::sole()->reason)->toBe('Change top-up');
});

test('the shift report and the drawer view list the movements', function () {
    $this->service->recordMovement($this->drawer, ['type' => 'out', 'amount' => 5000, 'reason' => 'Parking']);
    posActingAs($this->user);

    $page = posPage()->call('printShiftReport', $this->drawer->id)
        ->assertSee(__('Cash in / out'))
        ->assertSee('Parking');

    expect(collect($page->instance()->escposShiftReport($this->drawer->id))->pluck('left')->all())->toContain('Parking');

    Livewire::test(MovementsRelationManager::class, [
        'ownerRecord' => $this->drawer,
        'pageClass' => ViewCashDrawer::class,
    ])
        ->assertSee(__('Cash in / out'))
        ->assertCanSeeTableRecords(CashMovement::all())
        ->assertSee('Parking');
});

test('the backfill migration grants the movement permission to existing admin roles', function () {
    $admin = Role::where('name', 'admin')->where('company_id', Company::currentId())->firstOrFail();
    DB::table('permissions')->where('name', 'movement cash drawer')->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    (require database_path('migrations/2026_12_20_000001_grant_cash_drawer_movement_permission_to_admins.php'))->up();

    expect($admin->permissions()->where('name', 'movement cash drawer')->pluck('guard_name')->sort()->values()->all())
        ->toBe(['sanctum', 'web']);
});
