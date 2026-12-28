<?php

namespace App\Filament\Tenant\Pages\POS\Concerns;

use App\Enums\SalesChannel;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\Member;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Profile;
use App\Models\Tenants\Selling;
use App\Services\Tenants\SellingService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Throwable;

/**
 * Payment flow: methods by type (cash / qr / other / credit), submit through
 * SellingService::checkout(), server-totals rejection, closed-drawer handling,
 * success screen. Views: pos/payment/*.
 *
 * The sheet works on a snapshot of the totals taken when it opens
 * ($paymentSeen), as the mobile app does: the amount the cashier saw is sent as
 * expected_total, so a total that changed meanwhile is refused by the server
 * instead of charging a different amount.
 *
 * Owner: payment area.
 */
trait TakesPayment
{
    /** choose | success | rejected | error */
    public string $paymentStep = 'choose';

    public ?int $paymentMethodId = null;

    /**
     * Every payment method, loaded when the sheet opens.
     *
     * @var array<int, array{id: int, name: string, type: string, is_credit: bool, qris_image_url: ?string, channel: ?string}>
     */
    public array $paymentMethodList = [];

    /** Credit sale due date (Y-m-d), today + 14 days when the sheet opens. */
    public ?string $paymentDueDate = null;

    /**
     * The totals the cashier saw when the sheet opened.
     *
     * @var array{subtotal: float, total_discount_per_item: float, discount_price: float, tax: float, tax_price: float, amount_due: float, fee: float, fee_percent: float, channel: string}|array{}
     */
    public array $paymentSeen = [];

    /**
     * The recorded sale, for the success step.
     *
     * @var array<string, mixed>
     */
    public array $paymentResult = [];

    /**
     * Why the server refused the sale, for the rejected step.
     *
     * @var array{total_changed?: bool, messages?: array<int, string>, server?: array<string, float>}
     */
    public array $paymentRejection = [];

    /** Unexpected failure message, for the error step. */
    public ?string $paymentError = null;

    public function mountPayment(): void
    {
        $this->resetPayment();
    }

    /**
     * The Pay button. Refuses an empty cart or an order with issues, otherwise
     * opens the payment sheet with fresh methods and a snapshot of the totals.
     * $methodId preselects a method (coming back from the member sheet for a credit sale).
     */
    public function startPayment(?int $methodId = null): void
    {
        $this->cartChanged();

        if ($this->cartLines->isEmpty()) {
            $this->toast(__('The cart is empty'), 'danger');

            return;
        }

        $issues = method_exists($this, 'orderIssues') ? (array) $this->orderIssues() : [];
        if ($issues !== []) {
            $this->toast((string) reset($issues), 'danger');

            return;
        }

        $this->resetPayment();

        $this->paymentMethodList = $this->paymentMethodsFor($this->channel);

        $methods = collect($this->paymentMethodList);
        $preferred = $methods->firstWhere('id', $methodId) ?? ($methods->count() === 1
            ? $methods->first()
            : ($methods->first(fn (array $m): bool => $m['type'] === PaymentMethod::TYPE_CASH) ?? $methods->first()));
        $this->paymentMethodId = $preferred['id'] ?? null;

        $totals = $this->totals;
        $this->paymentSeen = [
            'subtotal' => (float) $totals['subtotal'],
            'total_discount_per_item' => (float) $totals['total_discount_per_item'],
            'discount_price' => (float) $totals['discount_price'],
            'tax' => (float) $totals['tax'],
            'tax_price' => (float) $totals['tax_price'],
            'amount_due' => (float) $totals['amount_due'],
            'fee' => (float) $totals['fee'],
            'fee_percent' => (float) $totals['fee_percent'],
            'channel' => (string) $totals['channel'],
        ];

        $this->dispatch('pos-open-sheet', name: 'payment');
    }

    /**
     * Pick where the order came from, inside the payment sheet: the channel
     * decides which methods are offered, so it is one decision, not two.
     * A delivery channel preselects its own method.
     */
    public function paymentSelectChannel(string $channel): void
    {
        $case = SalesChannel::tryFrom($channel);
        if (! $case) {
            $this->toast(__('Unknown sales channel'), 'danger');

            return;
        }

        $this->order['channel'] = $case->value;
        unset($this->channel);
        $this->cartChanged();

        $this->paymentMethodList = $this->paymentMethodsFor($case);

        $own = collect($this->paymentMethodList)->firstWhere('channel', $case->value);
        $this->paymentMethodId = $own['id']
            ?? collect($this->paymentMethodList)->firstWhere('type', PaymentMethod::TYPE_CASH)['id']
            ?? collect($this->paymentMethodList)->first()['id']
            ?? null;

        $this->paymentSeen['fee'] = (float) $this->totals['fee'];
        $this->paymentSeen['fee_percent'] = (float) $this->totals['fee_percent'];
        $this->paymentSeen['channel'] = $case->value;
    }

    /**
     * Send the sale. Cash uses the amount received; QR and other methods are paid
     * in full (payed = due); a credit sale needs a member and a due date and pays 0.
     */
    public function pay(
        int $paymentMethodId,
        float|int|string|null $payedMoney = null,
        ?string $dueDate = null,
        float|int|string|null $expectedTotal = null,
    ): void {
        if ($this->paymentStep !== 'choose') {
            return; // double submit: the first one already finished
        }

        $method = PaymentMethod::find($paymentMethodId);
        if (! $method) {
            $this->toast(__('Choose a payment method'), 'danger');

            return;
        }

        $this->cartChanged();
        if ($this->cartLines->isEmpty()) {
            $this->toast(__('The cart is empty'), 'danger');

            return;
        }

        $expected = $expectedTotal === null || $expectedTotal === ''
            ? (float) ($this->paymentSeen['amount_due'] ?? $this->totals['amount_due'])
            : $this->money($expectedTotal);
        $due = (float) $this->totals['amount_due'];
        $dueDate = $dueDate !== null && trim($dueDate) !== '' ? trim($dueDate) : null;

        if ($method->is_credit) {
            if (empty($this->order['member_id'])) {
                $this->toast(__('Choose a member first'), 'danger');

                return;
            }
            if ($dueDate === null) {
                $this->toast(__('Choose a due date'), 'danger');

                return;
            }
            $paid = 0.0;
        } elseif ($method->type === PaymentMethod::TYPE_CASH) {
            $paid = $this->money($payedMoney);
            if (abs($expected - $due) <= 0.009 && $paid + 0.0001 < $due) {
                $this->toast(__('Not enough cash'), 'danger');

                return;
            }
        } else {
            // QR / card / transfer: the customer pays exactly what they were shown.
            $paid = $expected;
        }

        try {
            $selling = app(SellingService::class)->checkout($this->checkoutInput(array_filter([
                'payment_method_id' => $method->id,
                'payed_money' => $paid,
                'due_date' => $method->is_credit ? $dueDate : null,
                'expected_total' => $expected,
            ], fn ($value) => $value !== null)));
        } catch (ValidationException $e) {
            $this->paymentRefused($e);

            return;
        } catch (Throwable $e) {
            report($e);
            $this->paymentStep = 'error';
            $this->paymentError = __('The sale could not be saved. Nothing was charged; try again.');

            return;
        }

        CartItem::query()->cashier()->delete();
        $this->resetSale();
        $this->paymentSucceeded($selling, $method);
    }

    /** Error step → back to choosing (the cart and the snapshot are kept). */
    public function retryPayment(): void
    {
        $this->paymentStep = 'choose';
        $this->paymentError = null;
    }

    /**
     * Quick cash amounts: the exact amount (rounded up), then the next round amount
     * per banknote, e.g. 61.000 → 61k, 62k, 65k, 70k, 80k, 100k. At most $max.
     *
     * @return array<int, float>
     */
    public function paymentQuickAmounts(float $due, int $max = 6): array
    {
        if ($due <= 0) {
            return [];
        }

        $notes = strtoupper($this->currency) === 'IDR'
            ? [1000, 2000, 5000, 10000, 20000, 50000, 100000]
            : [1, 2, 5, 10, 20, 50, 100];
        $exact = ceil($due);
        $amounts = [$exact];
        foreach ($notes as $note) {
            $next = ceil($exact / $note) * $note;
            if ($next > $exact) {
                $amounts[] = (float) $next;
            }
        }
        $amounts = array_values(array_unique($amounts));
        sort($amounts);

        return array_slice($amounts, 0, $max);
    }

    /** The member chosen for the order (credit sales need one). */
    #[Computed]
    public function paymentMember(): ?Member
    {
        return empty($this->order['member_id']) ? null : Member::find($this->order['member_id']);
    }

    /**
     * The methods a sale on $channel may use, as the sheet's list.
     *
     * @return array<int, array{id: int, name: string, type: string, is_credit: bool, qris_image_url: ?string, channel: ?string}>
     */
    private function paymentMethodsFor(?SalesChannel $channel): array
    {
        return PaymentMethod::query()
            ->availableToChannel($channel)
            ->orderBy('id')
            ->get()
            ->map(fn (PaymentMethod $method): array => [
                'id' => $method->id,
                'name' => (string) $method->name,
                'type' => $method->type,
                'is_credit' => (bool) $method->is_credit,
                'qris_image_url' => $method->qris_image_url,
                'channel' => $method->channel?->value,
            ])
            ->all();
    }

    private function resetPayment(): void
    {
        $this->paymentStep = 'choose';
        $this->paymentMethodId = null;
        $this->paymentDueDate = now(Profile::currentTimezone())->addDays(14)->toDateString();
        $this->paymentSeen = [];
        $this->paymentResult = [];
        $this->paymentRejection = [];
        $this->paymentError = null;
        unset($this->paymentMember);
    }

    private function paymentRefused(ValidationException $e): void
    {
        $errors = $e->errors();

        if (array_key_exists('cash_drawer', $errors)) {
            $this->toast(__('The shift was closed. Open a shift to continue selling.'), 'danger');
            $this->refreshShift();
            $this->dispatch('pos-close-sheet');

            return;
        }

        $this->cartChanged();
        $server = $this->totals;

        $this->paymentStep = 'rejected';
        $this->paymentRejection = [
            'total_changed' => array_key_exists('expected_total', $errors),
            'messages' => array_values(array_unique(array_merge(...array_values($errors)))),
            'server' => [
                'subtotal' => (float) $server['subtotal'],
                'total_discount_per_item' => (float) $server['total_discount_per_item'],
                'discount_price' => (float) $server['discount_price'],
                'tax' => (float) $server['tax'],
                'tax_price' => (float) $server['tax_price'],
                'amount_due' => (float) $server['amount_due'],
            ],
        ];
    }

    private function paymentSucceeded(Selling $selling, PaymentMethod $method): void
    {
        $selling = $selling->fresh() ?? $selling;
        $user = auth()->user();
        $timezone = self::historyTimezone();

        $this->paymentStep = 'success';
        $this->paymentResult = [
            'id' => $selling->id,
            'code' => (string) $selling->code,
            'is_cash' => $method->type === PaymentMethod::TYPE_CASH && ! $method->is_credit,
            'is_credit' => (bool) $method->is_credit,
            'total' => (float) $selling->grand_total_price,
            'paid' => (float) $selling->payed_money,
            'change' => (float) $selling->money_changes,
            'method' => (string) $method->name,
            'time' => $selling->created_at?->copy()->setTimezone($timezone)->translatedFormat('j M Y, H:i'),
            'cashier' => $user?->name ?: $user?->email,
        ];
    }
}
