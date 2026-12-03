<?php

use App\Filament\Tenant\Resources\MemberResource\Pages\EditMember;
use App\Filament\Tenant\Resources\MemberResource\RelationManagers\SellingsRelationManager;
use App\Models\Tenants\Member;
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
    actingAs(User::first());
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
});

test('the member edit page offers the transaction history tab', function () {
    $member = Member::factory()->create();

    $tabs = Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])
        ->instance()
        ->getRelationManagers();

    expect($tabs)->toContain(SellingsRelationManager::class)
        ->and(SellingsRelationManager::getTitle($member, EditMember::class))->toBe('Transaction History');
});

test('the transaction history only lists the member sellings', function () {
    $member = Member::factory()->create();
    $mine = sellingFor($member, 1000);
    $otherMember = sellingFor(Member::factory()->create(), 2000);
    $noMember = sellingFor(null, 3000);

    Livewire::test(SellingsRelationManager::class, [
        'ownerRecord' => $member,
        'pageClass' => EditMember::class,
    ])
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$otherMember, $noMember]);
});

test('the transaction history lists the newest selling first with the receipt columns', function () {
    $member = Member::factory()->create();
    $older = sellingFor($member, 1000, now()->subDay());
    $newer = sellingFor($member, 2500, now());

    Livewire::test(SellingsRelationManager::class, [
        'ownerRecord' => $member,
        'pageClass' => EditMember::class,
    ])
        ->assertCanSeeTableRecords([$newer, $older], inOrder: true)
        ->assertTableColumnExists('code')
        ->assertTableColumnExists('is_paid')
        ->assertTableColumnFormattedStateSet('grand_total_price', Number::currency(2500, Setting::get('currency', 'IDR'), config('app.locale')), $newer);
});

test('the transaction history is hidden from a user without selling access', function () {
    $member = Member::factory()->create();

    expect(SellingsRelationManager::canViewForRecord($member, EditMember::class))->toBeTrue();

    actingAs(User::factory()->create());

    expect(SellingsRelationManager::canViewForRecord($member, EditMember::class))->toBeFalse();
});

function sellingFor(?Member $member, int $totalPrice, ?DateTimeInterface $date = null): Selling
{
    return Selling::factory()->create([
        'member_id' => $member?->id,
        'date' => $date ?? now(),
        'money_changes' => 0,
        'total_qty' => 1,
        'total_price' => $totalPrice,
        'total_discount_per_item' => 0,
        'discount_price' => 0,
    ]);
}
