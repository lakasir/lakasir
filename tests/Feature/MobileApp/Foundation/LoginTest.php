<?php

use App\Livewire\App\Auth\Login;
use App\Models\Company;
use App\Models\Tenants\User;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabaseWithTenant::class);

test('a guest opening an app screen is sent to the app login', function () {
    get('/app')->assertRedirect(route('app.login'));
    get('/app/more')->assertRedirect(route('app.login'));
});

test('the login page renders for a guest', function () {
    get('/app/login')
        ->assertOk()
        ->assertSeeLivewire(Login::class)
        ->assertSee(__('Sign in'));
});

test('a user signs in with the same credentials as the admin panel', function () {
    $user = User::firstOrFail();

    Livewire::test(Login::class)
        ->set('email', $user->email)
        ->set('password', 'password')
        ->call('authenticate')
        ->assertHasNoErrors()
        ->assertRedirect(route('app.dashboard'));

    assertAuthenticatedAs($user, 'web');
    expect(session('company_id'))->toBe(Company::currentId())
        ->and($user->profile()->exists())->toBeTrue();
});

test('signing in no longer writes a timezone', function (?string $stored, ?string $expected) {
    $user = User::firstOrFail();
    $user->profile()->updateOrCreate([], ['timezone' => $stored]);

    Livewire::test(Login::class)
        ->set('email', $user->email)
        ->set('password', 'password')
        ->call('authenticate')
        ->assertHasNoErrors();

    expect($user->profile()->sole()->timezone)->toBe($expected);
})->with([
    'missing' => [
        null,
        null,
    ],
    'chosen' => [
        'Asia/Makassar',
        'Asia/Makassar',
    ],
]);

test('a wrong password is refused', function () {
    Livewire::test(Login::class)
        ->set('email', User::firstOrFail()->email)
        ->set('password', 'not-the-password')
        ->call('authenticate')
        ->assertHasErrors('email');

    assertGuest('web');
});

test('an admin panel intended url is not followed after signing in', function () {
    session(['url.intended' => url('/member/products')]);

    Livewire::test(Login::class)
        ->set('email', User::firstOrFail()->email)
        ->set('password', 'password')
        ->call('authenticate')
        ->assertRedirect(route('app.dashboard'));
});

test('an app intended url is followed after signing in', function () {
    session(['url.intended' => url('/app/more')]);

    Livewire::test(Login::class)
        ->set('email', User::firstOrFail()->email)
        ->set('password', 'password')
        ->call('authenticate')
        ->assertRedirect(url('/app/more'));
});

test('a signed-in user opening the login page goes to the dashboard', function () {
    actingAs(User::firstOrFail());

    Livewire::test(Login::class)->assertRedirect(route('app.dashboard'));
});

test('signing out ends the session and returns to the app login', function () {
    actingAs(User::firstOrFail());

    post('/app/logout')->assertRedirect(route('app.login'));

    assertGuest('web');
});
