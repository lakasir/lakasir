<?php

use App\Filament\Tenant\Pages\GeneralSetting;
use App\Filament\Tenant\Pages\TenantLogin;
use App\Models\Company;
use App\Models\Tenants\Profile;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    $this->withoutVite();
});

function joinSecondShop(User $user): Company
{
    $first = Company::currentId();

    $second = mockCompany('Toko Dua');
    $user->companies()->syncWithoutDetaching([$second->id => ['is_owner' => false]]);

    Company::find($first)->makeCurrent();

    return $second;
}

function withProfile(User $user): void
{
    (new Profile)->forceFill([
        'user_id' => $user->id,
        'phone' => '1',
        'address' => 'a',
        'locale' => 'en',
        'timezone' => 'UTC',
    ])->save();
}

test('a fresh session enters the default shop', function () {
    $user = User::firstOrFail();
    $first = Company::firstOrFail();
    $second = joinSecondShop($user);
    $user->forceFill(['default_company_id' => $second->id])->save();

    $first->makeCurrent();
    Company::forgetCurrent();

    actingAs($user)->get('/member')->assertOk();

    expect(Company::currentId())->toBe($second->id)
        ->and(session('company_id'))->toBe($second->id);
});

test('signing in enters the default shop even when the user holds no role there', function () {
    $user = User::firstOrFail();
    $second = joinSecondShop($user);
    $user->forceFill(['default_company_id' => $second->id])->save();

    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    Livewire::test(TenantLogin::class)
        ->fillForm(['email' => $user->email, 'password' => 'password'])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    expect(Company::currentId())->toBe($second->id)
        ->and(session('company_id'))->toBe($second->id);
});

test('signing in without a default enters the first shop', function () {
    $user = User::firstOrFail();
    $first = Company::firstOrFail();
    joinSecondShop($user);

    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    Livewire::test(TenantLogin::class)
        ->fillForm(['email' => $user->email, 'password' => 'password'])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    expect(Company::currentId())->toBe($first->id);
});

test('a default shop the user no longer belongs to falls back to the first shop', function () {
    $user = User::firstOrFail();
    $first = Company::firstOrFail();
    $second = joinSecondShop($user);
    $user->forceFill(['default_company_id' => $second->id])->save();
    $user->companies()->detach($second->id);

    $first->makeCurrent();
    Company::forgetCurrent();

    actingAs($user)->get('/member')->assertOk();

    expect(Company::currentId())->toBe($first->id);
});

test('the shop picked in the session wins over the default', function () {
    $user = User::firstOrFail();
    $first = Company::firstOrFail();
    $second = joinSecondShop($user);
    $user->forceFill(['default_company_id' => $second->id])->save();

    Company::forgetCurrent();

    actingAs($user)
        ->withSession(['company_id' => $first->id])
        ->get('/member')
        ->assertOk();

    expect(Company::currentId())->toBe($first->id);
});

test('the profile form stores the default shop', function () {
    $user = User::firstOrFail();
    $first = Company::firstOrFail();
    $second = joinSecondShop($user);
    withProfile($user);

    actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    Livewire::test(GeneralSetting::class)
        ->assertOk()
        ->set('profile.default_company_id', (string) $second->id)
        ->call('saveProfile')
        ->assertHasNoFormErrors();

    expect($user->fresh()->default_company_id)->toBe($second->id);
});

test('a shop the user does not belong to is refused as the default', function () {
    $user = User::firstOrFail();
    $outsider = Company::create(['name' => 'Toko Luar']);
    withProfile($user);

    actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    Livewire::test(GeneralSetting::class)
        ->assertOk()
        ->set('profile.default_company_id', (string) $outsider->id)
        ->call('saveProfile')
        ->assertHasFormErrors(['profile.default_company_id']);

    expect($user->fresh()->default_company_id)->toBeNull();
});
