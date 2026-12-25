<?php

use App\Features\EditProfile;
use App\Livewire\App\Profile\Edit;
use App\Models\Company;
use Illuminate\Support\Facades\Hash;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

test('a user with access general setting opens their profile', function () {
    actingAs(adminLaneUser(['access general setting']));

    get(route('app.profile'))->assertOk()->assertSee('staff@toko.test');
    get(route('app.more'))->assertOk()->assertSee(route('app.profile'), false);
});

test('the profile is forbidden and hidden from More without access general setting, like the Filament page', function () {
    actingAs(adminLaneUser());

    get(route('app.profile'))->assertForbidden();
    get(route('app.more'))->assertOk()->assertDontSee(route('app.profile'), false);
});

test('the profile saves name, locale, timezone, default shop and password', function () {
    $user = adminLaneUser(['access general setting']);
    actingAs($user);

    Livewire::test(Edit::class)
        ->set('form.timezone', null)
        ->call('save')
        ->assertHasErrors([
            'form.timezone',
            'form.locale',
        ])
        ->set('form.name', 'Nama Baru')
        ->set('form.timezone', 'Asia/Jakarta')
        ->set('form.locale', 'id')
        ->set('form.default_company_id', (string) Company::currentId())
        ->set('form.password', 'KataSandi-Baru-2026')
        ->set('form.password_confirmation', 'KataSandi-Baru-2026')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('app.profile'));

    $user->refresh();
    expect($user->name)->toBe('Nama Baru')
        ->and($user->default_company_id)->toBe(Company::currentId())
        ->and(Hash::check('KataSandi-Baru-2026', $user->password))->toBeTrue()
        ->and($user->profile()->first())->locale->toBe('id')->timezone->toBe('Asia/Jakarta');
});

test('the profile rejects a shop the user does not belong to and a taken email', function () {
    $user = adminLaneUser(['access general setting']);
    adminLaneUser([], 'taken@toko.test');
    $foreign = Company::create([
        'name' => 'Asing',
        'enabled' => true,
    ]);
    actingAs($user);

    Livewire::test(Edit::class)
        ->set('form.timezone', 'Asia/Jakarta')
        ->set('form.locale', 'en')
        ->set('form.email', 'taken@toko.test')
        ->set('form.default_company_id', (string) $foreign->id)
        ->call('save')
        ->assertHasErrors([
            'form.email',
            'form.default_company_id',
        ]);
});

test('the photo field follows the edit-profile feature', function () {
    actingAs(adminLaneUser(['access general setting']));

    Feature::deactivate(EditProfile::class);
    expect(Livewire::test(Edit::class)->instance()->photoEnabled())->toBeFalse();

    Feature::activate(EditProfile::class);
    expect(Livewire::test(Edit::class)->instance()->photoEnabled())->toBeTrue();
});
