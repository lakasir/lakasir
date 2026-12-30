<?php

namespace App\Livewire;

use App\Models\Tenants\User;
use App\Services\Tenants\InitialPriceLock;
use Livewire\Component;

/**
 * The button in the topbar that shows the cost again while the shop hides it.
 * The page is loaded again after an unlock, so every figure on it is current.
 */
class UnlockInitialPrice extends Component
{
    public string $password = '';

    public function unlock(): void
    {
        $this->validate(['password' => ['required', 'string']], [], ['password' => __('Password')]);

        /** @var User $user */
        $user = auth()->user();
        $error = InitialPriceLock::unlock($user, $this->password);
        $this->password = '';

        if ($error !== null) {
            $this->addError('password', $error);

            return;
        }

        $this->redirect(request()->header('Referer') ?: '/member');
    }

    public function render()
    {
        return view('livewire.unlock-initial-price', [
            'locked' => auth()->check() && InitialPriceLock::locked(),
        ]);
    }
}
