<?php

namespace App\Support;

use App\Models\Tenants\User;
use Illuminate\Support\Facades\Cookie;

/**
 * Which interface a person starts in: the mobile-first app at /app or the
 * desktop-first panel at /member. The choice is made on /onboard, carried in
 * the session and a cookie while signed out, and stored on the user only when
 * they asked for it to be always remembered.
 */
class InterfacePreference
{
    public const APP = 'app';

    public const MEMBER = 'member';

    public const COOKIE = 'interface';

    public const SESSION = 'interface';

    public const ALWAYS_REMEMBER_COOKIE = 'always_remember';

    public const ALWAYS_REMEMBER_SESSION = 'always_remember';

    /**
     * @return array<string, array{label: string, description: string}>
     */
    public static function options(): array
    {
        return [
            self::APP => [
                'label' => __('Mobile first'),
                'description' => __('A phone-sized till for the counter and the floor.'),
            ],
            self::MEMBER => [
                'label' => __('Desktop first'),
                'description' => __('The full back office: products, reports, settings.'),
            ],
        ];
    }

    public static function normalize(?string $mode): ?string
    {
        return array_key_exists($mode ?? '', self::options()) ? $mode : null;
    }

    public static function pending(): ?string
    {
        return self::normalize(session(self::SESSION))
            ?? self::normalize((string) request()->cookie(self::COOKIE));
    }

    public static function remember(string $mode, bool $always): string
    {
        $mode = self::normalize($mode) ?? self::APP;

        session()->put(self::SESSION, $mode);
        Cookie::queue(self::COOKIE, $mode, 60 * 24 * 365);

        session()->put(self::ALWAYS_REMEMBER_SESSION, $always);
        Cookie::queue(self::ALWAYS_REMEMBER_COOKIE, $always, 60 * 24 * 365);

        return $mode;
    }

    public static function saved(?User $user, string $fallback = self::MEMBER): string
    {
        return self::normalize($user?->preferred_interface) ?? $fallback;
    }

    /**
     * The interface a person enters at sign-in. A choice made on /onboard in
     * this session wins, then the account's own saved preference, then the
     * device cookie of a new account, then the login page's own default.
     * The result is remembered on the device, but written to the account only
     * for an "always" choice. The per-session choice is consumed so it never
     * overrides the preference of the next person to sign in on the same device.
     */
    public static function consume(User $user, string $fallback): string
    {
        $mode = self::normalize(session(self::SESSION))
            ?? self::normalize($user->preferred_interface)
            ?? self::normalize((string) request()->cookie(self::COOKIE))
            ?? $fallback;

        self::save($user, $mode);

        session()->forget(self::SESSION);
        Cookie::queue(self::COOKIE, $mode, 60 * 24 * 365);

        return $mode;
    }

    public static function save(User $user, string $mode): void
    {
        $always = Cookie::get(self::ALWAYS_REMEMBER_COOKIE) && session(self::ALWAYS_REMEMBER_SESSION);

        $user->forceFill(['preferred_interface' => $always ? $mode : null])->save();
    }

    public static function home(?string $mode = null): string
    {
        return self::normalize($mode) === self::APP
            ? route('app.dashboard')
            : route('filament.tenant.pages.dashboard');
    }

    public static function login(?string $mode = null): string
    {
        return self::normalize($mode) === self::APP
            ? route('app.login')
            : route('filament.tenant.auth.login');
    }

    /**
     * The intended URL to return to after signing in, only when it belongs to
     * the interface the person is entering.
     */
    public static function intended(string $mode): ?string
    {
        $intended = session()->pull('url.intended');
        $path = $intended ? (string) parse_url($intended, PHP_URL_PATH) : '';

        return self::isPathOf($path, $mode) ? $intended : null;
    }

    public static function isPathOf(string $path, string $mode): bool
    {
        $prefix = $mode === self::APP ? '/app' : '/member';

        return $path === $prefix || str_starts_with($path, $prefix.'/');
    }
}
