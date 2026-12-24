<?php

namespace App\Livewire\App\Pos;

use App\Features\PosV2;
use App\Livewire\App\Screen;
use App\Services\MobileApp\Pos\PosCart;
use App\Services\MobileApp\Pos\PosException;
use App\Services\MobileApp\Pos\PosShift;
use Livewire\Attributes\Computed;

/**
 * Base of the cashier screens: the POS v2 gate (create selling + PosV2 flag),
 * the server-side cart, the shift, and refusals shown as red toasts.
 */
abstract class PosScreen extends Screen
{
    protected string|array|null $permission = 'create selling';

    protected ?string $feature = PosV2::class;

    #[Computed]
    public function cart(): PosCart
    {
        return app(PosCart::class);
    }

    #[Computed]
    public function shift(): PosShift
    {
        return app(PosShift::class);
    }

    /**
     * Selling waits for an open shift when the store uses cash drawers.
     */
    protected function redirectWhenShiftClosed(): bool
    {
        if (! $this->shift->needsShift()) {
            return false;
        }

        $this->redirect(route('app.shift.open'), navigate: true);

        return true;
    }

    /**
     * Run a cart action; a PosException becomes a red toast. True when it went through.
     */
    protected function attempt(callable $action): bool
    {
        try {
            $action($this->cart);
        } catch (PosException $e) {
            $this->cart->forget();
            $this->toastError($e->getMessage());

            return false;
        }

        return true;
    }
}
