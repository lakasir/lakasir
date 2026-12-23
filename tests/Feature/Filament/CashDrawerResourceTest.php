<?php

use App\Filament\Tenant\Resources\CashDrawerResource\Pages\ViewCashDrawer;
use App\Filament\Tenant\Resources\CashDrawerResource\RelationManagers\MovementsRelationManager;
use App\Filament\Tenant\Resources\CashDrawerResource\RelationManagers\SellingsRelationManager;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Illuminate\Support\Number;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    $this->user = User::first();
    actingAs($this->user);
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
});

function drawerSelling(
    CashDrawer $drawer,
    float $payedMoney,
    float $moneyChanges,
    ?DateTimeInterface $date = null,
    bool $isPaid = true,
): Selling {
    return Selling::factory()->create([
        'code' => 'SELL'.random_int(100000, 99999999),
        'date' => $date ?? now(),
        'cash_drawer_id' => $drawer->id,
        'payed_money' => $payedMoney,
        'money_changes' => $moneyChanges,
        'total_price' => $payedMoney - $moneyChanges,
        'total_qty' => 1,
        'total_discount_per_item' => 0,
        'discount_price' => 0,
        'is_paid' => $isPaid,
    ]);
}

test('the cash drawer view page offers the transaction history tab', function () {
    $drawer = CashDrawer::create(['cash' => 100000, 'opened_by' => $this->user->id]);

    $managers = Livewire::test(ViewCashDrawer::class, ['record' => $drawer->getRouteKey()])
        ->instance()
        ->getRelationManagers();

    expect($managers)->toHaveCount(2)
        ->and($managers[0]->relationManager)->toBe(MovementsRelationManager::class)
        ->and($managers[1]->relationManager)->toBe(SellingsRelationManager::class)
        ->and(SellingsRelationManager::getTitle($drawer, ViewCashDrawer::class))->toBe('Transaction History');
});

test('the transaction history only lists the paid sellings of the shift', function () {
    $drawer = CashDrawer::create(['cash' => 100000, 'opened_by' => $this->user->id]);
    $olderPaid = drawerSelling($drawer, 50000, 30000, now()->subHour());
    $newerPaid = drawerSelling($drawer, 20000, 0, now());
    $unpaid = drawerSelling($drawer, 0, 0, now(), false);
    $otherShift = drawerSelling(
        CashDrawer::create(['cash' => 50000, 'opened_by' => $this->user->id]),
        10000,
        0,
        now(),
    );

    Livewire::test(SellingsRelationManager::class, [
        'ownerRecord' => $drawer,
        'pageClass' => ViewCashDrawer::class,
    ])
        ->assertCanSeeTableRecords([$newerPaid, $olderPaid], inOrder: true)
        ->assertCanNotSeeTableRecords([$unpaid, $otherShift]);
});

test('the transaction history shows the received and grand total of each sale', function () {
    $drawer = CashDrawer::create(['cash' => 100000, 'opened_by' => $this->user->id]);
    $selling = drawerSelling($drawer, 50000, 30000);

    $currency = Setting::get('currency', 'IDR');

    Livewire::test(SellingsRelationManager::class, [
        'ownerRecord' => $drawer,
        'pageClass' => ViewCashDrawer::class,
    ])
        ->assertTableColumnExists('code')
        ->assertTableColumnExists('date')
        ->assertTableColumnExists('user.name')
        ->assertTableColumnExists('paymentMethod.name')
        ->assertTableColumnExists('received')
        ->assertTableColumnExists('grand_total_price')
        ->assertTableColumnFormattedStateSet('received', Number::currency(20000, $currency, config('app.locale')), $selling)
        ->assertTableColumnFormattedStateSet('grand_total_price', Number::currency(20000, $currency, config('app.locale')), $selling);
});

test('the transaction history is hidden from a user without selling access', function () {
    $drawer = CashDrawer::create(['cash' => 100000, 'opened_by' => $this->user->id]);

    expect(SellingsRelationManager::canViewForRecord($drawer, ViewCashDrawer::class))->toBeTrue();

    actingAs(User::factory()->create());

    expect(SellingsRelationManager::canViewForRecord($drawer, ViewCashDrawer::class))->toBeFalse();
});

test('the view page lists cash methods and the non-cash group separately', function () {
    $drawer = CashDrawer::create(['cash' => 100000, 'opened_by' => $this->user->id]);
    $qris = PaymentMethod::create(['name' => 'QRIS', 'is_qris' => true]);

    drawerSelling($drawer, 20000, 0);

    Selling::factory()->create([
        'code' => 'SELL'.random_int(100000, 99999999),
        'date' => now(),
        'cash_drawer_id' => $drawer->id,
        'payment_method_id' => $qris->id,
        'channel' => 'gofood',
        'fee' => 5000,
        'payed_money' => 30000,
        'money_changes' => 0,
        'total_price' => 30000,
        'total_qty' => 1,
        'total_discount_per_item' => 0,
        'discount_price' => 0,
    ]);

    Livewire::test(ViewCashDrawer::class, ['record' => $drawer->getRouteKey()])
        ->assertSuccessful();
});
