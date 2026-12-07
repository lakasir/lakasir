<?php

use App\Filament\Tenant\Pages\TenantLogin;
use App\Filament\Tenant\Resources\CompanyResource;
use App\Filament\Tenant\Resources\UserResource;
use App\Models\Company;
use App\Models\Tenants\Selling;
use App\Models\Tenants\User;
use App\Services\ProvisionCompany;
use App\Services\UserCompanyAssignment;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabaseWithTenant::class);

function crossCompanyShop(string $domain = 'dua.lakasir.test'): array
{
    $owner = User::create(['email' => 'dua@mail.com', 'password' => bcrypt('password')]);
    $company = app(ProvisionCompany::class)->create(['name' => 'Toko Dua', 'owner' => $owner]);
    $company->update(['domain' => $domain]);

    return [$company, $owner->fresh()];
}

function crossCompanySelling(): Selling
{
    return Selling::forceCreate([
        'date' => now(),
        'code' => 'INV'.uniqid(),
        'payed_money' => 100000,
        'money_changes' => 0,
        'total_price' => 100000,
        'total_qty' => 1,
        'is_paid' => true,
    ]);
}

test('signing in on a shop domain is refused and leaves no session behind', function () {
    crossCompanyShop();
    $member = User::firstOrFail();

    Company::forgetCurrent();

    postJson('http://dua.lakasir.test/api/auth/login', [
        'email' => $member->email,
        'password' => 'password',
    ])->assertForbidden();

    expect(auth('web')->check())->toBeFalse()
        ->and($member->tokens()->count())->toBe(0);

    $this->get('/member')->assertRedirect('/member/login')
        ->assertSessionMissing('company_id');
});

test('the panel login refuses a user who does not belong to the shop on the host', function () {
    [$second] = crossCompanyShop();
    $member = User::firstOrFail();

    $this->withoutVite();
    $second->makeCurrent();
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    Livewire::test(TenantLogin::class)
        ->fillForm(['email' => $member->email, 'password' => 'password'])
        ->call('authenticate')
        ->assertHasFormErrors(['email']);

    expect(Filament::auth()->check())->toBeFalse()
        ->and(session('company_id'))->toBeNull();
});

test('the panel does not open a user of another shop', function () {
    [, $stranger] = crossCompanyShop();

    Company::firstOrFail()->makeCurrent();
    actingAs(User::firstOrFail());
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    $this->get(UserResource::getUrl('edit', ['record' => $stranger]))->assertNotFound();
});

test('the panel still opens a user of the current shop', function () {
    $company = Company::firstOrFail();
    $kasir = User::create(['email' => 'kasir@toko.test', 'password' => bcrypt('password')]);
    $kasir->companies()->syncWithoutDetaching([$company->id => ['is_owner' => false]]);

    actingAs(User::firstOrFail());
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    $this->get(UserResource::getUrl('edit', ['record' => $kasir]))->assertOk();
});

test('the panel does not open a shop the actor may not assign users to', function () {
    [$second] = crossCompanyShop();

    Company::firstOrFail()->makeCurrent();
    actingAs(User::firstOrFail());
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    $this->get(CompanyResource::getUrl('edit', ['record' => $second]))->assertNotFound();
});

test('the panel opens a shop the actor owns elsewhere', function () {
    $actor = User::firstOrFail();
    $mine = Company::create(['name' => 'Toko Sendiri']);
    $actor->companies()->syncWithoutDetaching([$mine->id => ['is_owner' => true]]);

    Company::firstOrFail()->makeCurrent();
    actingAs($actor);
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    $this->get(CompanyResource::getUrl('edit', ['record' => $mine]))->assertOk();
});

test('transactions of one shop are invisible in another', function () {
    Company::firstOrFail()->makeCurrent();
    $selling = crossCompanySelling();

    [, $stranger] = crossCompanyShop();

    Company::forgetCurrent();

    $headers = ['Authorization' => 'Bearer '.$stranger->createToken('pos')->plainTextToken];

    $list = getJson('/api/transaction/selling', $headers)->assertOk();

    expect($list->json('data.data'))->toBe([]);

    getJson("/api/transaction/selling/{$selling->id}", $headers)->assertNotFound();
});

test('an owner can still move a user into a shop they own', function () {
    $actor = User::firstOrFail();
    $target = Company::create(['name' => 'Toko Sendiri']);
    $actor->companies()->syncWithoutDetaching([$target->id => ['is_owner' => true]]);

    $kasir = User::create(['email' => 'kasir.pindah@toko.test', 'password' => bcrypt('password')]);
    $kasir->companies()->syncWithoutDetaching([Company::firstOrFail()->id => ['is_owner' => false]]);

    Company::firstOrFail()->makeCurrent();

    app(UserCompanyAssignment::class)->syncMembers($target, [$kasir->id], $actor);

    expect($kasir->fresh()->companies->pluck('id')->all())
        ->toContain(Company::firstOrFail()->id, $target->id);
});
