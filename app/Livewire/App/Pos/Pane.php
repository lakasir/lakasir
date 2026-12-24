<?php

namespace App\Livewire\App\Pos;

use App\Services\MobileApp\Pos\PosReceipts;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;

/**
 * The cashier's right pane from 840px, inside app.pos: the cart stays in the pane, Pay opens payment
 * in a modal over the POS and the recorded sale (print, new sale) is shown in the same modal; closing
 * it returns to the cart. Cart, payment and success are the components of the phone routes (Cart,
 * Payment, Success) rendered with `pane`, so markup and actions are shared. In the URL: ?pay=1 for the
 * payment modal, ?pay=1&sale=ID for the success state. A cart change from the catalog closes the modal.
 */
class Pane extends PosScreen
{
    public const STEPS = ['cart', 'payment', 'success'];

    #[Url(as: 'pay', except: false)]
    public bool $paying = false;

    #[Url(as: 'sale', except: null)]
    public ?int $sale = null;

    #[Locked]
    public string $step = 'cart';

    public int $version = 0;

    public function mount(): void
    {
        $this->show($this->sale ? 'success' : ($this->paying ? 'payment' : 'cart'), $this->sale);
    }

    #[On('app-pos-pane')]
    public function show(string $step, ?int $sale = null): void
    {
        if (! in_array($step, self::STEPS, true) || ($step === 'success' && ! ($sale && app(PosReceipts::class)->printable($sale)))) {
            $step = 'cart';
        }

        $this->step = $step;
        $this->paying = $step !== 'cart';
        $this->sale = $step === 'success' ? $sale : null;
        $this->version++;
    }

    public function cartChanged(): void
    {
        $this->show('cart');
    }

    public function render()
    {
        return view('livewire.app.pos.pane');
    }
}
