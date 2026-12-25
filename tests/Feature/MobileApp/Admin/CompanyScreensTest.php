<?php

use App\Livewire\App\Companies\Form;
use App\Livewire\App\Companies\Switcher;
use App\Models\Company;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

test('the shop list shows my shops to the owner', function () {
    actingAs(adminLaneOwner());

    get(route('app.companies.index'))->assertOk()->assertSee(Company::getCurrent()->name);
});

test('shops are forbidden without ownership or assign user', function () {
    actingAs(adminLaneUser(['read user']));

    get(route('app.companies.index'))->assertForbidden();
});

test('shops open with assign user', function () {
    actingAs(adminLaneUser(['assign user']));

    get(route('app.companies.index'))->assertOk();
});

test('a shop is edited and its members synced through the assignment service', function () {
    $owner = adminLaneOwner();
    $staff = adminLaneUser();
    $company = Company::getCurrent();
    actingAs($owner);

    $component = Livewire::test(Form::class, ['record' => $company->id])
        ->assertSet('form.name', $company->name)
        ->assertSee('data-test="company-users"', false);

    $members = collect($component->get('form.users'))->reject(fn ($id) => (int) $id === $staff->id)->values()->all();

    $component
        ->set('form.name', 'Toko Berubah')
        ->set('form.domain', 'berubah.test')
        ->set('form.users', $members)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('app.companies.index'));

    expect($company->fresh())->name->toBe('Toko Berubah')->domain->toBe('berubah.test')
        ->and($company->users()->whereKey($staff->id)->exists())->toBeFalse()
        ->and($company->users()->whereKey($owner->id)->exists())->toBeTrue();
});

test('a shop the user does not belong to cannot be edited', function () {
    actingAs(adminLaneOwner());
    $other = Company::create([
        'name' => 'Toko Lain',
        'enabled' => true,
    ]);

    get(route('app.companies.edit', ['record' => $other->id]))->assertNotFound();
});

test('a new shop is provisioned and becomes current', function () {
    $owner = adminLaneOwner();
    $previous = Company::getCurrent();
    actingAs($owner);

    Livewire::test(Form::class)
        ->call('save')
        ->assertHasErrors('form.name')
        ->set('form.name', 'Cabang Dua')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('app.companies.index'));

    $company = Company::where('name', 'Cabang Dua')->firstOrFail();
    expect(session('company_id'))->toBe($company->id)
        ->and($owner->isOwner($company->id))->toBeTrue();

    $previous->makeCurrent();
});

test('the shop switcher puts an enabled shop of mine in the session', function () {
    $owner = adminLaneOwner();
    $current = Company::getCurrent();
    $second = Company::create([
        'name' => 'Cabang B',
        'enabled' => true,
    ]);
    $disabled = Company::create([
        'name' => 'Cabang Mati',
        'enabled' => false,
    ]);
    $foreign = Company::create([
        'name' => 'Bukan Saya',
        'enabled' => true,
    ]);
    $owner->companies()->syncWithoutDetaching([
        $second->id => ['is_owner' => true],
        $disabled->id => ['is_owner' => true],
    ]);
    $current->makeCurrent();
    actingAs($owner);

    get(route('app.shops.switch'))->assertOk()->assertSee('Cabang B')->assertDontSee('Bukan Saya');

    Livewire::test(Switcher::class)
        ->call('switchTo', $disabled->id)
        ->assertDispatched('app-toast', type: 'danger')
        ->call('switchTo', $foreign->id)
        ->assertDispatched('app-toast', type: 'danger');

    expect(session('company_id'))->not->toBe($foreign->id);

    Livewire::test(Switcher::class)
        ->call('switchTo', $second->id)
        ->assertRedirect(route('app.dashboard'));

    expect(session('company_id'))->toBe($second->id);
});
