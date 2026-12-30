<?php

namespace App\Services\MobileApp\Offline;

use App\Enums\SalesChannel;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Selling;
use App\Services\MobileApp\Pos\PosCart;
use App\Services\Tenants\SellingService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Replays a sale the till already took: queued offline (app.offline.sync), or paid online without a clear
 * answer (app.pos.checkout with replay, $online: voucher, friend price and credit are kept). The till's
 * client reference is stored on the sale (unique), so the same sale sent twice is stored once and the
 * second answer is the stored sale.
 *
 * The customer has paid and left, so the sale is stored at the total the till took (expected_total). When
 * the server computes another total (price, tax, an expired voucher, discounts switched off) the gap is
 * booked as order discount (negative when the price dropped), written in the note and returned as a
 * difference for the cashier. The sale belongs to the shift it was made in, also when that shift has
 * closed since. Without a known shift a closed drawer holds the sale. Anything else (stock, a product
 * that is gone) is refused with the reasons and stays on the till for the cashier to decide.
 *
 * Statuses: synced (201), duplicate (200), held (409), rejected (422).
 */
class OfflineSync
{
    public function __construct(private SellingService $sellings) {}

    /**
     * @param  array<string, mixed>  $input  the checkoutInput the till built (POS-STATE.md)
     * @param  list<int>  $serverCartIds  server cart lines an offline cart of an older till started from
     * @return array{status: string, http: int, selling?: array<string, mixed>, differences?: list<array<string, mixed>>, errors?: array<string, list<string>>, message?: string}
     */
    public function replay(string $reference, array $input, ?string $soldAt = null, ?int $shiftId = null, array $serverCartIds = []): array
    {
        $existing = $this->existing($reference);
        if ($existing) {
            $this->clearServerCart($serverCartIds);

            return $this->stored('duplicate', 200, $existing, []);
        }

        $method = PaymentMethod::find($input['payment_method_id'] ?? null);
        if ($method?->is_credit) {
            return $this->refused('rejected', 422, ['payment_method_id' => [__('Credit sales need a connection.')]]);
        }

        $clean = $this->clean($input, $soldAt);

        try {
            return $this->store($reference, $clean, $shiftId, $serverCartIds, []);
        } catch (ValidationException $e) {
            $errors = $e->errors();

            if (isset($errors['cash_drawer'])) {
                return $this->refused('held', 409, $errors, __('Open a shift to send this sale.'));
            }

            if (array_diff(array_keys($errors), [
                'expected_total',
                'payed_money',
            ]) !== []) {
                return $this->refused('rejected', 422, $errors);
            }

            return $this->storeAsServerComputes($reference, $clean, $method, $shiftId, $serverCartIds);
        } catch (UniqueConstraintViolationException $e) {
            $existing = $this->existing($reference);
            if (! $existing) {
                throw $e;
            }

            return $this->stored('duplicate', 200, $existing, []);
        }
    }

    public function existing(string $reference): ?Selling
    {
        return Selling::query()->with('paymentMethod')->where('client_reference', $reference)->first();
    }

    /**
     * Only the fields a sale taken offline can carry. Voucher, friend price and credit are
     * online-only, so they are forced off whatever the till sent. The sales channel is kept;
     * SellingService checks its payment method and computes its fee from the shop settings.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function clean(array $input, ?string $soldAt = null): array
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

        return array_filter([
            'products' => $products,
            'member_id' => empty($input['member_id']) ? null : $input['member_id'],
            'table_id' => empty($input['table_id']) ? null : $input['table_id'],
            'discount_price' => (float) ($input['discount_price'] ?? 0),
            'voucher' => null,
            'note' => $note !== '' ? mb_substr($note, 0, 255) : null,
            'friend_price' => false,
            'channel' => (SalesChannel::tryFrom((string) ($input['channel'] ?? '')) ?? SalesChannel::Direct)->value,
            'payment_method_id' => $input['payment_method_id'] ?? null,
            'payed_money' => (float) ($input['payed_money'] ?? 0),
            'expected_total' => isset($input['expected_total']) && is_numeric($input['expected_total']) ? (float) $input['expected_total'] : null,
            'date' => $this->soldAt($soldAt),
        ], fn ($value, $key) => $value !== null || in_array($key, [
            'voucher',
            'payment_method_id',
        ], true), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * The checks of SellingService::checkout() that still apply to a sale that already happened: products,
     * price units, stock, payment method, member. Its discounts and its total are not judged again, and the
     * method the customer paid with counts also when it was deleted since.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    private function storeAsServerComputes(string $reference, array $input, ?PaymentMethod $method, ?int $shiftId, array $serverCartIds): array
    {
        $offlineTotal = $input['expected_total'] ?? null;
        $received = (float) ($input['payed_money'] ?? 0);
        unset($input['expected_total']);

        $due = (float) $this->sellings->calculate($input)['amount_due'];
        $isCash = $method?->type === PaymentMethod::TYPE_CASH;
        $input['payed_money'] = $isCash ? max($received, $due) : $due;

        $differences = [];
        if ($offlineTotal !== null && abs((float) $offlineTotal - $due) > 0.009) {
            $differences[] = [
                'type' => 'total_changed',
                'offline' => (float) $offlineTotal,
                'server' => $due,
            ];
        }
        if ($isCash && $received + 0.0001 < $due) {
            $differences[] = [
                'type' => 'cash_short',
                'received' => $received,
                'recorded' => $due,
                'short' => $due - $received,
            ];
        }

        try {
            return $this->store($reference, $input, $shiftId, $serverCartIds, $differences);
        } catch (ValidationException $e) {
            return $this->refused('rejected', 422, $e->errors());
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<int>  $serverCartIds
     * @param  list<array<string, mixed>>  $differences
     */
    private function store(string $reference, array $input, ?int $shiftId, array $serverCartIds, array $differences): array
    {
        $selling = $this->sellings->checkout($input, $reference);

        if ($shiftId !== null && $selling->cash_drawer_id !== null && (int) $selling->cash_drawer_id !== $shiftId) {
            $differences[] = [
                'type' => 'shift_changed',
                'offline' => $shiftId,
                'server' => (int) $selling->cash_drawer_id,
            ];
        }

        $this->clearServerCart($serverCartIds);

        return $this->stored('synced', 201, $selling->load('paymentMethod'), $differences);
    }

    /**
     * The offline cart started from these server cart lines: the sale is stored now, so
     * they must not be sold again in /member. Only tills from before the local cart send these ids.
     *
     * @param  list<int>  $ids
     */
    private function clearServerCart(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        CartItem::query()->where('user_id', auth()->id())->whereIn('id', $ids)->delete();

        if (CartItem::query()->where('user_id', auth()->id())->doesntExist()) {
            app(PosCart::class)->resetOrder();
        }
    }

    private function soldAt(?string $soldAt): ?string
    {
        if ($soldAt === null || trim($soldAt) === '') {
            return null;
        }

        try {
            $at = Carbon::parse($soldAt)->setTimezone((string) config('app.timezone', 'UTC'));
        } catch (Throwable) {
            return null;
        }

        $now = now();

        return ($at->greaterThan($now) ? $now : $at)->format('Y-m-d H:i:s');
    }

    /**
     * @param  list<array<string, mixed>>  $differences
     */
    private function stored(string $status, int $http, Selling $selling, array $differences): array
    {
        return [
            'status' => $status,
            'http' => $http,
            'selling' => [
                'id' => $selling->id,
                'code' => (string) $selling->code,
                'amount_due' => (float) $selling->grand_total_price,
                'payed_money' => (float) $selling->payed_money,
                'money_changes' => (float) $selling->money_changes,
                'payment_method' => $selling->paymentMethod?->name,
                'url' => route('app.pos.success', ['record' => $selling->id]),
            ],
            'differences' => $differences,
        ];
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    private function refused(string $status, int $http, array $errors, ?string $message = null): array
    {
        return [
            'status' => $status,
            'http' => $http,
            'errors' => $errors,
            'message' => $message ?? (string) (collect($errors)->flatten()->first() ?? __('The sale was not accepted')),
        ];
    }
}
