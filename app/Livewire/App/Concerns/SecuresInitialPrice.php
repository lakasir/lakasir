<?php

namespace App\Livewire\App\Concerns;

use App\Models\Tenants\SecureInitialPrice;
use App\Models\Tenants\Setting;
use Illuminate\Support\Facades\Hash;

/**
 * The shop setting `secure_initial_price_enabled` hides initial prices until
 * the user types their secure initial price password (or, without one, their
 * login password), the same check as SecureInitialPriceController::verify().
 * An unlock lasts a few minutes for this session. Screens render the
 * `livewire.app.partials.unlock-initial-price` sheet, show amounts with
 * <x-ui.initial-price :locked="$this->initialPriceLocked()"> (or
 * initialPriceText() for plain strings), and may override initialPriceUnlocked()
 * to load the hidden values.
 */
trait SecuresInitialPrice
{
    public string $initialPricePassword = '';

    protected ?bool $initialPriceLockedCache = null;

    public function initialPriceLocked(): bool
    {
        return $this->initialPriceLockedCache ??= Setting::get('secure_initial_price_enabled', false)
            && (int) session($this->initialPriceSessionKey(), 0) < now()->getTimestamp();
    }

    /**
     * A masked placeholder while locked, else the amount formatted as money
     * (a non-numeric value is returned unchanged, e.g. a preformatted report cell).
     */
    public function initialPriceText(mixed $amount): string
    {
        if ($this->initialPriceLocked()) {
            return '••••••';
        }

        return is_numeric($amount) ? price_format((float) $amount) : (string) $amount;
    }

    public function unlockInitialPrice(): void
    {
        $this->validate(
            ['initialPricePassword' => ['required', 'string']],
            [],
            ['initialPricePassword' => __('Password')],
        );

        $user = auth()->user();
        $secure = SecureInitialPrice::query()->where('user_id', $user->getKey())->first();
        $valid = $secure
            ? Hash::check($this->initialPricePassword, $secure->password)
            : Hash::check($this->initialPricePassword, $user->password);

        $this->initialPricePassword = '';

        if (! $valid) {
            $this->addError('initialPricePassword', __('The password is not valid.'));

            return;
        }

        session()->put($this->initialPriceSessionKey(), now()->addMinutes(15)->getTimestamp());
        $this->initialPriceLockedCache = null;

        $this->closeSheet();
        $this->toast(__('Initial price unlocked'));
        $this->initialPriceUnlocked();
    }

    protected function initialPriceUnlocked(): void {}

    protected function initialPriceSessionKey(): string
    {
        return 'app.catalog.initial_price_unlocked_until.'.auth()->id();
    }
}
