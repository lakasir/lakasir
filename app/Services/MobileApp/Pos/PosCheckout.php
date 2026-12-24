<?php

namespace App\Services\MobileApp\Pos;

use App\Enums\SalesChannel;
use App\Features\PaymentShortcutButton;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Services\Tenants\SellingService;
use Illuminate\Validation\ValidationException;

/**
 * Payment for the mobile POS, the same rules as POS v2 (TakesPayment): methods per
 * sales channel, cash / QR / other / credit, the totals snapshot sent as
 * expected_total, and SellingService::checkout() as the only way a sale is stored.
 */
class PosCheckout
{
    /**
     * @return array<int, array{id: int, name: string, type: string, is_credit: bool, qris_image_url: ?string, channel: ?string}>
     */
    public function methodsFor(?SalesChannel $channel): array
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

    /**
     * The method to preselect: the asked one, the channel's own, the only one, cash, the first.
     */
    public function preferredMethodId(array $methods, ?int $wanted = null, ?SalesChannel $channel = null): ?int
    {
        $methods = collect($methods);

        $method = $methods->firstWhere('id', $wanted)
            ?? ($channel && $channel->isDelivery() ? $methods->firstWhere('channel', $channel->value) : null)
            ?? ($methods->count() === 1 ? $methods->first() : null)
            ?? $methods->firstWhere('type', PaymentMethod::TYPE_CASH)
            ?? $methods->first();

        return $method['id'] ?? null;
    }

    /**
     * The totals the cashier sees when payment starts; amount_due is sent as expected_total.
     *
     * @return array{subtotal: float, total_discount_per_item: float, discount_price: float, tax: float, tax_price: float, amount_due: float, fee: float, fee_percent: float, channel: string}
     */
    public function snapshot(array $totals): array
    {
        return [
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
    }

    /**
     * Quick cash amounts (Cashier v1 payment shortcut buttons, POS v2 quick amounts):
     * the exact amount rounded up, then the next round amount per banknote.
     *
     * @return array<int, float>
     */
    public function quickAmounts(float $due, int $max = 6): array
    {
        if ($due <= 0 || ! feature(PaymentShortcutButton::class)) {
            return [];
        }

        $notes = strtoupper((string) Setting::get('currency', 'IDR')) === 'IDR'
            ? [1000, 2000, 5000, 10000, 20000, 50000, 100000]
            : [1, 2, 5, 10, 20, 50, 100];
        $exact = ceil($due);
        $amounts = [(float) $exact];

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

    /**
     * Send the sale. Cash uses the amount received; QR and other methods pay the
     * expected total; credit needs a member and a due date and pays 0.
     *
     * @throws PosException a refusal before anything is sent
     * @throws ValidationException the server refused the sale (totals changed, closed drawer...)
     */
    public function pay(PosCart $cart, int $paymentMethodId, float|int|string|null $payedMoney, ?string $dueDate, float|int|string|null $expectedTotal): Selling
    {
        $method = PaymentMethod::find($paymentMethodId);
        if (! $method) {
            throw new PosException(__('Choose a payment method'));
        }

        $cart->forget();
        if ($cart->isEmpty()) {
            throw new PosException(__('The cart is empty'));
        }

        $due = (float) $cart->totals()['amount_due'];
        $expected = $expectedTotal === null || $expectedTotal === '' ? $due : $cart->money($expectedTotal);
        $dueDate = $dueDate !== null && trim($dueDate) !== '' ? trim($dueDate) : null;

        if ($method->is_credit) {
            if (empty($cart->order()['member_id'])) {
                throw new PosException(__('Choose a member first'));
            }
            if ($dueDate === null) {
                throw new PosException(__('Choose a due date'));
            }
            $paid = 0.0;
        } elseif ($method->type === PaymentMethod::TYPE_CASH) {
            $paid = $cart->money($payedMoney);
            if (abs($expected - $due) <= 0.009 && $paid + 0.0001 < $due) {
                throw new PosException(__('Not enough cash'));
            }
        } else {
            $paid = $expected;
        }

        $selling = app(SellingService::class)->checkout($cart->checkoutInput(array_filter([
            'payment_method_id' => $method->id,
            'payed_money' => $paid,
            'due_date' => $method->is_credit ? $dueDate : null,
            'expected_total' => $expected,
        ], fn ($value) => $value !== null)));

        $cart->complete();

        return $selling;
    }
}
