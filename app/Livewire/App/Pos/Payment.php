<?php

namespace App\Livewire\App\Pos;

use App\Enums\SalesChannel;
use App\Livewire\App\Pos\Concerns\PicksMember;
use App\Services\MobileApp\Pos\PosCart;
use App\Services\MobileApp\Pos\PosCheckout;
use App\Services\MobileApp\Pos\PosException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Throwable;

/**
 * Payment (POS v2 TakesPayment): sales channel, methods for it, cash with keypad and
 * quick amounts, QRIS image, other methods, credit (member + due date). Works on the
 * totals snapshot taken on mount, sent as expected_total. Success → app.pos.success, or, with
 * `pane` (the app.pos right pane from 840px), the pane's success step.
 */
class Payment extends PosScreen
{
    use PicksMember;

    #[Url(as: 'method', except: null)]
    public ?int $wantedMethod = null;

    /** choose | rejected | error */
    #[Locked]
    public string $step = 'choose';

    /**
     * @var array<int, array{id: int, name: string, type: string, is_credit: bool, qris_image_url: ?string, channel: ?string}>
     */
    #[Locked]
    public array $methods = [];

    public ?int $methodId = null;

    #[Locked]
    public array $seen = [];

    public ?string $dueDate = null;

    #[Locked]
    public array $rejection = [];

    #[Locked]
    public ?string $error = null;

    #[Locked]
    public bool $hasMember = false;

    #[Locked]
    public bool $pane = false;

    public function mount(bool $pane = false): void
    {
        $this->pane = $pane;

        if ($this->redirectWhenShiftClosed()) {
            return;
        }

        $this->start($this->wantedMethod);
    }

    public function start(?int $methodId = null): void
    {
        $this->cart->forget();

        if ($this->cart->isEmpty()) {
            $this->leave(__('The cart is empty'), route('app.pos'));

            return;
        }

        $issues = $this->cart->issues();
        if ($issues !== []) {
            $this->leave((string) reset($issues), route('app.pos.cart'));

            return;
        }

        $checkout = app(PosCheckout::class);
        $channel = $this->cart->channel();

        $this->step = 'choose';
        $this->rejection = [];
        $this->error = null;
        $this->dueDate = now()->addDays(14)->toDateString();
        $this->methods = $checkout->methodsFor($channel);
        $this->methodId = $checkout->preferredMethodId($this->methods, $methodId);
        $this->seen = $checkout->snapshot($this->cart->totals());
        $this->memberSelected();
    }

    /**
     * The channel decides which methods are offered; a delivery channel preselects its own.
     */
    public function selectChannel(string $channel): void
    {
        $case = null;

        if (! $this->attempt(function (PosCart $cart) use ($channel, &$case): void {
            $case = $cart->setChannel($channel);
        })) {
            return;
        }

        $checkout = app(PosCheckout::class);
        $this->methods = $checkout->methodsFor($case);
        $this->methodId = $checkout->preferredMethodId($this->methods, null, $case);
        $this->seen = $checkout->snapshot($this->cart->totals());
    }

    public function pay(int $paymentMethodId, float|int|string|null $payedMoney = null, ?string $dueDate = null, float|int|string|null $expectedTotal = null): void
    {
        if ($this->step !== 'choose') {
            return;
        }

        try {
            $selling = app(PosCheckout::class)->pay(
                $this->cart,
                $paymentMethodId,
                $payedMoney,
                $dueDate,
                $expectedTotal ?? ($this->seen['amount_due'] ?? null),
            );
        } catch (PosException $e) {
            $this->toastError($e->getMessage());

            return;
        } catch (ValidationException $e) {
            $this->refused($e);

            return;
        } catch (Throwable $e) {
            report($e);
            $this->step = 'error';
            $this->error = __('The sale could not be saved. Nothing was charged; try again.');

            return;
        }

        if ($this->pane) {
            $this->dispatch('app-pos-pane', step: 'success', sale: $selling->id)->to(Pane::class);
            $this->dispatch('app-pos-pane-changed')->to(Catalog::class);

            return;
        }

        $this->redirect(route('app.pos.success', ['record' => $selling->id]), navigate: true);
    }

    protected function memberSelected(): void
    {
        $this->hasMember = ! empty($this->cart->order()['member_id']);
    }

    public function retry(): void
    {
        $this->start($this->methodId);
    }

    /**
     * @return array<int, float>
     */
    public function quickAmounts(): array
    {
        return app(PosCheckout::class)->quickAmounts((float) ($this->seen['amount_due'] ?? 0));
    }

    public function channels(): array
    {
        return SalesChannel::cases();
    }

    public function render()
    {
        return view('livewire.app.pos.payment')->title(__('Payment'));
    }

    /**
     * Payment cannot start: back to the cart (the pane's cart step, or the phone route) with a red toast.
     */
    private function leave(string $message, string $url): void
    {
        if ($this->pane) {
            $this->toastError($message);
            $this->dispatch('app-pos-pane', step: 'cart')->to(Pane::class);

            return;
        }

        $this->flashToast($message, 'danger');
        $this->redirect($url, navigate: true);
    }

    private function refused(ValidationException $e): void
    {
        $errors = $e->errors();

        if (array_key_exists('cash_drawer', $errors)) {
            $this->flashToast(__('The shift was closed. Open a shift to continue selling.'), 'danger');
            $this->redirect(route('app.shift.open'), navigate: true);

            return;
        }

        $this->cart->forget();
        $server = $this->cart->totals();

        $this->step = 'rejected';
        $this->rejection = [
            'total_changed' => array_key_exists('expected_total', $errors),
            'messages' => array_values(array_unique(array_merge(...array_values($errors)))),
            'server' => app(PosCheckout::class)->snapshot($server),
        ];
    }
}
