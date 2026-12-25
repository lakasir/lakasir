<?php

use App\Features\Member as MemberFeature;
use App\Livewire\App\Members\Form;
use App\Livewire\App\Members\Index;
use App\Livewire\App\Members\Show;
use App\Models\Tenants\Member;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Feature::activate(MemberFeature::class);
});

test('the member list renders and searches', function () {
    actingAs(adminLaneOwner());
    Member::create([
        'name' => 'Budi Santoso',
        'identity_number' => '111',
        'code' => 'M-1',
    ]);
    Member::create([
        'name' => 'Siti Aminah',
        'identity_number' => '222',
        'code' => 'M-2',
    ]);

    get(route('app.members.index'))->assertOk()->assertSee('Budi Santoso');

    Livewire::test(Index::class)
        ->set('search', 'Siti')
        ->assertSee('Siti Aminah')
        ->assertDontSee('Budi Santoso');
});

test('members are forbidden without read member', function () {
    actingAs(adminLaneUser());

    get(route('app.members.index'))->assertForbidden();
});

test('members are forbidden while the feature is off', function () {
    actingAs(adminLaneOwner());
    Feature::deactivate(MemberFeature::class);

    get(route('app.members.index'))->assertForbidden();
});

test('creating a member needs create member', function () {
    actingAs(adminLaneUser(['read member']));

    get(route('app.members.create'))->assertForbidden();
});

test('a member is created, validated and updated', function () {
    actingAs(adminLaneOwner());

    Livewire::test(Form::class)
        ->call('save')
        ->assertHasErrors([
            'form.name',
            'form.identity_number',
        ])
        ->set('form.name', 'Andi')
        ->set('form.identity_number', '3201')
        ->set('form.identity_type', 'ktp')
        ->set('form.code', 'MB-9')
        ->set('form.joined_date', '2026-12-01')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    $member = Member::where('name', 'Andi')->firstOrFail();
    expect($member->identity_type)->toBe('ktp');

    Livewire::test(Form::class, ['record' => $member->id])
        ->assertSet('form.joined_date', '2026-12-01')
        ->set('form.address', 'Jl. Merdeka')
        ->call('save')
        ->assertHasNoErrors();

    expect($member->fresh()->address)->toBe('Jl. Merdeka');

    Livewire::test(Form::class)
        ->set('form.name', 'Dobel')
        ->set('form.identity_number', '1')
        ->set('form.code', 'MB-9')
        ->call('save')
        ->assertHasErrors('form.code');
});

test('the member detail shows the transaction history', function () {
    $member = Member::create([
        'name' => 'Rina',
        'identity_number' => '9',
    ]);
    actingAs(adminLaneOwner());

    get(route('app.members.show', ['record' => $member->id]))->assertOk()->assertSee('Rina')->assertSee('data-test="member-sellings"', false);
});

test('the member transaction history needs read selling', function () {
    $member = Member::create([
        'name' => 'Rina',
        'identity_number' => '9',
    ]);
    actingAs(adminLaneUser(['read member']));

    get(route('app.members.show', ['record' => $member->id]))->assertOk()->assertDontSee('data-test="member-sellings"', false);
});

test('a member is deleted from the detail screen', function () {
    actingAs(adminLaneOwner());
    $member = Member::create([
        'name' => 'Hapus',
        'identity_number' => '5',
    ]);

    Livewire::test(Show::class, ['record' => $member->id])
        ->call('confirmDelete', $member->id, $member->name)
        ->assertDispatched('app-confirm')
        ->call('deleteRecord', $member->id)
        ->assertRedirect(route('app.members.index'));

    expect(Member::find($member->id))->toBeNull();
});
