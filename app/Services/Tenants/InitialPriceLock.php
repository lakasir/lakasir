<?php

namespace App\Services\Tenants;

use App\Models\Company;
use App\Models\Tenants\SecureInitialPrice;
use App\Models\Tenants\Setting;
use App\Models\Tenants\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Whether the cost is hidden from this user in this shop: the setting
 * `secure_initial_price_enabled` is on and the session holds no running unlock.
 * Every screen, PDF and download of /member and /app asks here, so they agree.
 */
class InitialPriceLock
{
    public const MASK = '••••••';

    private const MINUTES = 15;

    private const ATTEMPTS = 5;

    public static function locked(): bool
    {
        return Setting::get('secure_initial_price_enabled', false)
            && (int) session(self::sessionKey(), 0) < now()->getTimestamp();
    }

    /**
     * Unlock with the password of the shop. Until the owner sets one, who may
     * manage the lock uses the login password and nobody else gets in. Returns
     * why it was refused, or null when the cost is shown.
     */
    public static function unlock(User $user, string $password): ?string
    {
        if (! self::hasPassword() && ! self::mayUseLoginPassword($user)) {
            return __('The shop owner has not set an initial price password yet.');
        }

        if ($refusal = self::countAttempt($user)) {
            return $refusal;
        }

        if (! self::matches($user, $password)) {
            return __('The password is not valid.');
        }

        self::clearAttempts($user);
        session()->put(self::sessionKey(), now()->addMinutes(self::MINUTES)->getTimestamp());

        return null;
    }

    /**
     * Shops from before the shared password may hold one per user: each of them
     * works until the owner sets a new one.
     */
    public static function matches(User $user, string $password): bool
    {
        $hashes = SecureInitialPrice::query()->pluck('password');

        if ($hashes->isEmpty()) {
            return self::mayUseLoginPassword($user) && Hash::check($password, $user->password);
        }

        return $hashes->contains(fn (string $hash): bool => Hash::check($password, $hash));
    }

    public static function hasPassword(): bool
    {
        return SecureInitialPrice::query()->exists();
    }

    /**
     * Replace the password of the shop in context. Only its owner may.
     */
    public static function setPassword(User $owner, string $password): void
    {
        abort_unless($owner->isOwner(), 403);

        DB::transaction(function () use ($owner, $password): void {
            SecureInitialPrice::query()->delete();
            SecureInitialPrice::create([
                'user_id' => $owner->getKey(),
                'password' => Hash::make($password),
            ]);
        });

        session()->forget(self::sessionKey());
    }

    /**
     * The web permission, also for the API: cashier roles may hold the sanctum one.
     */
    private static function mayUseLoginPassword(User $user): bool
    {
        return $user->isOwner() || $user->checkPermissionTo('enable secure initial price', 'web');
    }

    /**
     * Count a password attempt. The panel, /app and the API share the limit.
     * Returns why the attempt is refused, or null when it may be checked.
     */
    public static function countAttempt(User $user): ?string
    {
        $key = self::attemptsKey($user);

        if (RateLimiter::hit($key, self::MINUTES * 60) <= self::ATTEMPTS) {
            return null;
        }

        return __('Too many attempts. Try again in :minutes minutes.', [
            'minutes' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60)),
        ]);
    }

    public static function clearAttempts(User $user): void
    {
        RateLimiter::clear(self::attemptsKey($user));
    }

    /**
     * The data as it may be shown: while locked, without the figures that are,
     * or give away, the cost.
     *
     * @param  iterable<mixed>  $data
     * @return array<mixed>
     */
    public static function hide(iterable $data): array
    {
        return self::locked() ? self::mask($data) : collect($data)->all();
    }

    /**
     * @param  iterable<mixed>  $data
     * @return array<mixed>
     */
    private static function mask(iterable $data): array
    {
        return collect($data)->map(fn (mixed $value, int|string $key): mixed => match (true) {
            is_iterable($value) => self::mask($value),
            preg_match('/cost|profit|initial_price/', (string) $key) === 1 => self::MASK,
            default => $value,
        })->all();
    }

    private static function attemptsKey(User $user): string
    {
        return 'initial-price-unlock:'.$user->getKey();
    }

    private static function sessionKey(): string
    {
        return 'initial_price_unlocked_until.'.Company::currentId().'.'.auth()->id();
    }
}
