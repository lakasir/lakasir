<?php

use App\Filament\Tenant\Resources\CompanyResource;
use App\Models\Company;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

function panelUser(string $email, bool $isOwner): User
{
    $user = User::create([
        'name' => $email,
        'email' => $email,
        'password' => bcrypt('password'),
    ]);

    $user->companies()->syncWithoutDetaching([Company::currentId() => ['is_owner' => $isOwner]]);

    return $user->fresh();
}

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
});

test('an owner can access the company resource', function () {
    actingAs(User::firstOrFail());

    expect(CompanyResource::canAccess())->toBeTrue();
});

test('a member of the company who is not its owner cannot access the company resource', function () {
    actingAs(panelUser('kasir@toko.test', false));

    expect(CompanyResource::canAccess())->toBeFalse();
});

test('an owner of another company cannot access this company resource', function () {
    $user = panelUser('owner.lain@toko.test', false);

    $other = Company::create(['name' => 'Toko Lain']);
    $user->companies()->syncWithoutDetaching([$other->id => ['is_owner' => true]]);

    actingAs($user->fresh());

    expect(CompanyResource::canAccess())->toBeFalse();
});
