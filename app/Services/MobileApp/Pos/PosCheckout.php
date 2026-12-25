<?php

namespace App\Services\MobileApp\Pos;

use App\Enums\SalesChannel;
use App\Features\PaymentShortcutButton;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Services\Tenants\SellingService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Payment for the mobile POS, the same rules as POS v2 (TakesPayment): methods per
 * sales channel, cash / QR / other / credit, the total the cashier saw sent as
 * expected_total, and SellingService::checkout() as the only way a sale is stored.
 * The cart is local to the browser (POS-STATE.md); store() takes its checkout input.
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
            ? [
                1000,
                2000,
                5000,
                10000,
                20000,
                50000,
                100000,
            ]
            : [
                1,
                2,
                5,
                10,
                20,
                50,
                100,
            ];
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
     * The checkout input of a local cart (resources/js/mobile/offline/store.js checkoutInput()),
     * keeping only the fields a sale carries. Prices and totals are always recomputed by
     * SellingService; nothing the browser computed is trusted.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function clean(array $input): array
    {
        $products = [];
        foreach ((array) ($input['products'] ?? []) as $line) {
            if (! is_array($line)) {
                continue;
            }
            $products[] = array_filter([
                'product_id' => $line['product_id'] ?? null,
                'qty' => $line['qty'] ?? null,
                'discount_price' => (float) ($line['discount_price'] ?? 0),
                'price_unit_id' => empty($line['price_unit_id']) ? null : $line['price_unit_id'],
                'note' => isset($line['note']) && trim((string) $line['note']) !== '' ? mb_substr(trim((string) $line['note']), 0, 255) : null,
            ], fn ($value) => $value !== null);
        }

        $note = trim((string) ($input['note'] ?? ''));
        $voucher = trim((string) ($input['voucher'] ?? ''));
        $friend = (bool) ($input['friend_price'] ?? false);
        $channel = SalesChannel::tryFrom((string) ($input['channel'] ?? '')) ?? SalesChannel::Direct;
        $dueDate = trim((string) ($input['due_date'] ?? ''));

        return array_filter([
            'products' => $products,
            'member_id' => empty($input['member_id']) ? null : $input['member_id'],
            'table_id' => empty($input['table_id']) ? null : $input['table_id'],
            'discount_price' => $voucher !== '' ? 0.0 : max(0.0, (float) ($input['discount_price'] ?? 0)),
            'voucher' => $voucher !== '' ? $voucher : null,
            'note' => $note !== '' ? mb_substr($note, 0, 255) : null,
            'friend_price' => $friend,
            'total_price' => $friend && isset($input['total_price']) && is_numeric($input['total_price']) ? (float) $input['total_price'] : null,
            'channel' => $channel->value,
            'payment_method_id' => $input['payment_method_id'] ?? null,
            'payed_money' => isset($input['payed_money']) && is_numeric($input['payed_money']) ? (float) $input['payed_money'] : null,
            'due_date' => $dueDate !== '' ? $dueDate : null,
            'expected_total' => isset($input['expected_total']) && is_numeric($input['expected_total']) ? (float) $input['expected_total'] : null,
        ], fn ($value, $key) => $value !== null || in_array($key, [
            'voucher',
            'payment_method_id',
        ], true), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * SellingService::calculate() of a local cart, or null when the input cannot be priced
     * (a product that is gone).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>|null
     */
    public function totals(array $input): ?array
    {
        try {
            return app(SellingService::class)->calculate(array_merge(['payment_method_id' => null], $this->clean($input)));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Store the sale of a local cart, online. Cash uses the amount received; QR and other
     * methods pay the expected total; credit needs a member and a due date and pays 0. The
     * client reference makes a retry return the stored sale instead of a second one.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws PosException a refusal before anything is sent
     * @throws ValidationException the server refused the sale (totals changed, closed drawer...)
     */
    public function store(array $input, string $reference): Selling
    {
        $existing = $this->existing($reference);
        if ($existing) {
            return $existing;
        }

        $input = $this->clean($input);
        $method = PaymentMethod::find($input['payment_method_id'] ?? null);
        if (! $method) {
            throw new PosException(__('Choose a payment method'));
        }

        if (($input['products'] ?? []) === []) {
            throw new PosException(__('The cart is empty'));
        }

        $due = $this->totals($input)['amount_due'] ?? null;
        $expected = $input['expected_total'] ?? $due;

        if ($method->is_credit) {
            if (empty($input['member_id'])) {
                throw new PosException(__('Choose a member first'));
            }
            if (empty($input['due_date'])) {
                throw new PosException(__('Choose a due date'));
            }
            $paid = 0.0;
        } elseif ($method->type === PaymentMethod::TYPE_CASH) {
            $paid = (float) ($input['payed_money'] ?? 0);
            if ($due !== null && $expected !== null && abs((float) $expected - (float) $due) <= 0.009 && $paid + 0.0001 < (float) $due) {
                throw new PosException(__('Not enough cash'));
            }
        } else {
            $paid = (float) ($expected ?? 0);
        }

        $input['payment_method_id'] = $method->id;
        $input['payed_money'] = $paid;
        if ($expected !== null) {
            $input['expected_total'] = (float) $expected;
        }
        if (! $method->is_credit) {
            unset($input['due_date']);
        }

        try {
            return app(SellingService::class)->checkout($input, $reference);
        } catch (UniqueConstraintViolationException $e) {
            return $this->existing($reference) ?? throw $e;
        }
    }

    public function existing(string $reference): ?Selling
    {
        return Selling::query()->with('paymentMethod')->where('client_reference', $reference)->first();
    }

    /**
     * What the success screen shows of a stored sale.
     *
     * @return array<string, mixed>
     */
    public function summary(Selling $selling): array
    {
        $selling->loadMissing([
            'paymentMethod',
            'user',
        ]);
        $method = $selling->paymentMethod;

        return [
            'id' => $selling->id,
            'client_reference' => $selling->client_reference,
            'code' => (string) $selling->code,
            'amount_due' => (float) $selling->grand_total_price,
            'payed_money' => (float) $selling->payed_money,
            'money_changes' => (float) $selling->money_changes,
            'payment_method' => $method?->name,
            'method' => (string) ($method?->name ?? ''),
            'is_cash' => $method && $method->type === PaymentMethod::TYPE_CASH && ! $method->is_credit,
            'is_credit' => (bool) $method?->is_credit,
            'cashier' => (string) ($selling->user?->name ?: $selling->user?->email),
            'created_at' => $selling->created_at?->toIso8601String(),
            'url' => route('app.pos.history.show', ['record' => $selling->id]),
        ];
    }
}
