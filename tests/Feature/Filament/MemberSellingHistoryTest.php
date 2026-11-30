<?php

use App\Filament\Tenant\Resources\MemberResource\Pages\EditMember;
use App\Filament\Tenant\Resources\MemberResource\RelationManagers\SellingsRelationManager;
use App\Models\Tenants\Member;
use App\Models\Tenants\Selling;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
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

    expect($tabs)->toContain(SellingsRelationManager::class);
});

test('the transaction history only lists the member sellings', function () {
    $member = Member::factory()->create();
    $mine = Selling::factory()->create(['member_id' => $member->id, 'money_changes' => 0, 'total_qty' => 1, 'total_price' => 1000]);
    $other = Selling::factory()->create(['money_changes' => 0, 'total_qty' => 1, 'total_price' => 2000]);

    Livewire::test(SellingsRelationManager::class, [
        'ownerRecord' => $member,
        'pageClass' => EditMember::class,
    ])
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$other]);
});
