<?php

namespace Tests\Unit\Support;

use App\Models\Tenants\User;
use App\Support\InterfacePreference;
use Illuminate\Support\Facades\Cookie;
use Tests\RefreshDatabaseWithTenant;

uses(RefreshDatabaseWithTenant::class);

describe('InterfacePreference', function () {
    test('options', function () {
        $options = InterfacePreference::options();
        expect($options)->toBeArray();
        expect($options)->toHaveKeys(['app', 'member']);
    });

    test('normalize', function () {
        expect(InterfacePreference::normalize('app'))->toBe('app');
        expect(InterfacePreference::normalize('member'))->toBe('member');
        expect(InterfacePreference::normalize('invalid'))->toBeNull();
        expect(InterfacePreference::normalize(null))->toBeNull();
    });

    test('pending', function () {
        session()->put(InterfacePreference::SESSION, 'app');
        expect(InterfacePreference::pending())->toBe('app');
        session()->forget(InterfacePreference::SESSION);

        request()->cookies->set(InterfacePreference::COOKIE, 'member');
        expect(InterfacePreference::pending())->toBe('member');

        request()->cookies->set(InterfacePreference::COOKIE, 'invalid');
        expect(InterfacePreference::pending())->toBeNull();
    });

    test('remember stores valid mode in session and queued cookies', function () {
        $mode = InterfacePreference::remember('member', true);

        expect($mode)->toBe('member')
            ->and(session(InterfacePreference::SESSION))->toBe('member')
            ->and(session(InterfacePreference::ALWAYS_REMEMBER_SESSION))->toBeTrue()
            ->and(Cookie::queued(InterfacePreference::COOKIE))->not->toBeNull()
            ->and(Cookie::queued(InterfacePreference::COOKIE)->getValue())->toBe('member')
            ->and(Cookie::queued(InterfacePreference::ALWAYS_REMEMBER_COOKIE))->not->toBeNull()
            ->and((bool) Cookie::queued(InterfacePreference::ALWAYS_REMEMBER_COOKIE)->getValue())->toBeTrue();
    });

    test('remember normalizes invalid mode to APP', function () {
        $mode = InterfacePreference::remember('invalid', false);

        expect($mode)->toBe(InterfacePreference::APP)
            ->and(session(InterfacePreference::SESSION))->toBe(InterfacePreference::APP)
            ->and(session(InterfacePreference::ALWAYS_REMEMBER_SESSION))->toBeFalse()
            ->and(Cookie::queued(InterfacePreference::COOKIE))->not->toBeNull()
            ->and(Cookie::queued(InterfacePreference::COOKIE)->getValue())->toBe(InterfacePreference::APP)
            ->and(Cookie::queued(InterfacePreference::ALWAYS_REMEMBER_COOKIE))->not->toBeNull()
            ->and((bool) Cookie::queued(InterfacePreference::ALWAYS_REMEMBER_COOKIE)->getValue())->toBeFalse();
    });

    test('saved returns the user preference or the fallback', function () {
        $user = User::first();

        expect(InterfacePreference::saved(null))->toBe(InterfacePreference::MEMBER)
            ->and(InterfacePreference::saved($user, InterfacePreference::APP))->toBe(InterfacePreference::APP);

        $user->preferred_interface = InterfacePreference::APP;

        expect(InterfacePreference::saved($user))->toBe(InterfacePreference::APP);
    });

    test('consume resolves the mode by priority and clears the session choice', function (
        ?string $session,
        ?string $preferred,
        ?string $cookie,
        string $expected,
    ) {
        $user = User::first();
        $user->forceFill(['preferred_interface' => $preferred])->save();
        session()->put(InterfacePreference::SESSION, $session);
        request()->cookies->set(InterfacePreference::COOKIE, $cookie);

        expect(InterfacePreference::consume($user, InterfacePreference::APP))->toBe($expected)
            ->and(session()->has(InterfacePreference::SESSION))->toBeFalse()
            ->and(Cookie::queued(InterfacePreference::COOKIE)->getValue())->toBe($expected);
    })->with([
        'session wins' => ['member', 'app', 'app', 'member'],
        'saved preference beats cookie' => [null, 'member', 'app', 'member'],
        'cookie beats fallback' => [null, null, 'member', 'member'],
        'fallback' => [null, null, null, 'app'],
    ]);

    test('save stores the mode only when always remember is on', function (
        ?string $preferred,
        bool $always,
        ?string $expected,
    ) {
        $user = User::first();
        $user->forceFill(['preferred_interface' => $preferred])->save();
        session()->put(InterfacePreference::ALWAYS_REMEMBER_SESSION, $always);
        request()->cookies->set(InterfacePreference::ALWAYS_REMEMBER_COOKIE, $always);

        InterfacePreference::save($user, InterfacePreference::APP);

        expect($user->fresh()->preferred_interface)->toBe($expected);
    })->with([
        'stores a new mode' => [null, true, 'app'],
        'keeps the same mode' => ['app', true, 'app'],
        'clears when off' => ['member', false, null],
    ]);

    test('home', function () {
        expect(InterfacePreference::home('app'))->toBe(route('app.dashboard'))
            ->and(InterfacePreference::home('member'))->toBe(route('filament.tenant.pages.dashboard'))
            ->and(InterfacePreference::home())->toBe(route('filament.tenant.pages.dashboard'));
    });

    test('login', function () {
        expect(InterfacePreference::login('app'))->toBe(route('app.login'))
            ->and(InterfacePreference::login('member'))->toBe(route('filament.tenant.auth.login'))
            ->and(InterfacePreference::login())->toBe(route('filament.tenant.auth.login'));
    });

    test('intended returns the url only for the entered interface', function () {
        session()->put('url.intended', url('/app/cart'));
        expect(InterfacePreference::intended('app'))->toBe(url('/app/cart'))
            ->and(session()->has('url.intended'))->toBeFalse();

        session()->put('url.intended', url('/member/products'));
        expect(InterfacePreference::intended('app'))->toBeNull()
            ->and(InterfacePreference::intended('member'))->toBeNull();
    });

    test('isPathOf', function (string $path, string $mode, bool $expected) {
        expect(InterfacePreference::isPathOf($path, $mode))->toBe($expected);
    })->with([
        ['/app', 'app', true],
        ['/app/cart', 'app', true],
        ['/apple', 'app', false],
        ['/member/products', 'member', true],
        ['/member', 'app', false],
        ['', 'member', false],
    ]);
});
