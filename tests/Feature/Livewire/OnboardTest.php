<?php

use App\Filament\Tenant\Pages\TenantLogin;
use App\Livewire\App\Auth\Login as AppLogin;
use App\Livewire\Onboard;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cookie;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabaseWithTenant::class);

test('the chooser previews both interfaces', function () {
    Livewire::test(Onboard::class)
        ->assertOk()
        ->assertSet('mode', 'app')
        ->assertSee(__('Mobile first'))
        ->assertSee(__('Desktop first'))
        ->assertSeeHtml('data-test="interface-app"')
        ->assertSeeHtml('data-test="interface-member"');
});

test('the root page sends a visitor to the chooser', function () {
    get('/')->assertRedirect(route('onboard'));
});

test('the chooser remembers a choice in the session and on the device', function () {
    Livewire::test(Onboard::class)
        ->call('choose', 'member')
        ->call('proceed')
        ->assertRedirect(route('filament.tenant.auth.login'));

    expect(session('interface'))->toBe('member')
        ->and(Cookie::queued('interface')?->getValue())->toBe('member');
});

test('a remembered choice preselects the chooser', function () {
    $this->withCookie('interface', 'member')
        ->get(route('onboard'))
        ->assertOk()
        ->assertSee('data-test="interface-mode" value="member"', false);
});

test('a guest choosing the mobile app continues into the app login', function () {
    Livewire::test(Onboard::class)
        ->call('choose', 'app')
        ->call('proceed')
        ->assertRedirect(route('app.login'));

    expect(session('interface'))->toBe('app');
});

test('the choice made on the chooser follows the app sign-in', function () {
    session(['interface' => 'member']);

    $user = User::firstOrFail();

    Livewire::test(AppLogin::class)
        ->set('email', $user->email)
        ->set('password', 'password')
        ->call('authenticate')
        ->assertRedirect(route('filament.tenant.pages.dashboard'));

    expect($user->fresh()->preferred_interface)->toBe('member')
        ->and(session()->has('interface'))->toBeFalse();
});

test('the choice made on the chooser follows the member sign-in', function () {
    session(['interface' => 'app']);

    $user = User::firstOrFail();

    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    Livewire::test(TenantLogin::class)
        ->fillForm(['email' => $user->email, 'password' => 'password'])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect(route('app.dashboard'));

    expect($user->fresh()->preferred_interface)->toBe('app');
});

test('a saved preference wins over the login page in use', function () {
    $user = User::firstOrFail();
    $user->forceFill(['preferred_interface' => 'app'])->save();

    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    Livewire::test(TenantLogin::class)
        ->fillForm(['email' => $user->email, 'password' => 'password'])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect(route('app.dashboard'));
});

test('the login page used decides only when no preference was ever made', function () {
    $user = User::firstOrFail();

    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    Livewire::test(TenantLogin::class)
        ->fillForm(['email' => $user->email, 'password' => 'password'])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect(route('filament.tenant.pages.dashboard'));

    expect($user->fresh()->preferred_interface)->toBe('member');
});

test('a signed-in user switching interface saves the choice', function () {
    $user = User::firstOrFail();

    actingAs($user);

    Livewire::test(Onboard::class)
        ->call('choose', 'member')
        ->call('proceed')
        ->assertRedirect(route('filament.tenant.pages.dashboard'));

    expect($user->fresh()->preferred_interface)->toBe('member')
        ->and(session('interface'))->toBe('member');
});

test('the chooser preselects the interface a signed-in user saved', function () {
    $user = User::firstOrFail();
    $user->forceFill(['preferred_interface' => 'member'])->save();

    actingAs($user);

    Livewire::test(Onboard::class)->assertSet('mode', 'member');
});

test('a signed-in visitor of the app login is sent to the saved interface', function () {
    $user = User::firstOrFail();
    $user->forceFill(['preferred_interface' => 'member'])->save();

    actingAs($user);

    Livewire::test(AppLogin::class)->assertRedirect(route('filament.tenant.pages.dashboard'));
});

test('a signed-in visitor of the member login is sent to the saved interface', function () {
    $user = User::firstOrFail();
    $user->forceFill(['preferred_interface' => 'app'])->save();

    actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    Livewire::test(TenantLogin::class)->assertRedirect(route('app.dashboard'));
});

test('the panel login offers the interface chooser', function () {
    get(route('filament.tenant.auth.login'))
        ->assertOk()
        ->assertSee(route('onboard'))
        ->assertSee(__('Change interface'));
});

test('the app login offers the interface chooser', function () {
    get(route('app.login'))
        ->assertOk()
        ->assertSee(route('onboard'))
        ->assertSee(__('Change interface'));
});

test('the panel user menu offers the interface chooser', function () {
    $user = User::firstOrFail();
    $user->forceFill(['preferred_interface' => 'member'])->save();

    actingAs($user)->get('/member')
        ->assertOk()
        ->assertSee(route('onboard'));
});

test('an intended url of the entered interface is still followed', function () {
    session(['interface' => 'app', 'url.intended' => url('/app/more')]);

    Livewire::test(AppLogin::class)
        ->set('email', User::firstOrFail()->email)
        ->set('password', 'password')
        ->call('authenticate')
        ->assertRedirect(url('/app/more'));
});

test('an intended url of the other interface is dropped', function () {
    session(['interface' => 'member', 'url.intended' => url('/app/more')]);

    Livewire::test(AppLogin::class)
        ->set('email', User::firstOrFail()->email)
        ->set('password', 'password')
        ->call('authenticate')
        ->assertRedirect(route('filament.tenant.pages.dashboard'));
});
