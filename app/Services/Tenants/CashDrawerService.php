<?php

namespace App\Services\Tenants;

use App\Enums\CashMovementType;
use App\Enums\SalesChannel;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\CashMovement;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Receivable;
use App\Models\Tenants\ReceivablePayment;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CashDrawerService
{
    /**
     * Totals for one shift. Money is what was actually received for each paid
     * sale (payed money minus change), split into two groups:
     *
     * - `cash_methods` — `PaymentMethod::type() === 'cash'`. These are what
     *   should be in the drawer on top of the opening cash.
     * - `non_cash` — every other method plus delivery channels. Shown so the
     *   turnover is complete, never reconciled: QRIS settles H+1 at the
     *   earliest, delivery platforms pay out weekly, and the bank feed is not
     *   read here, so any per-shift difference would just be a timing artefact.
     *
     * One source of truth for "is this till money": the accessor, not the
     * `is_cash` flag. A method ticked both `is_cash` and `is_qris` reports `qr`
     * and is therefore non-cash.
     *
     * Cash put in or taken out of the till during the shift (movements) moves
     * the expected cash too, so a paid-out parking fee does not read as short.
     *
     * `payment_methods` and `channels` are kept as aliases of the two groups
     * above: the mobile POS reads `payment_methods` to list the per-method
     * breakdown, and dropping it silently emptied that part of its shift
     * summary. The route is not versioned, so the old keys stay.
     */
    public function summary(CashDrawer $cashDrawer): array
    {
        /** @var Collection<int, Selling> $sellings */
        $sellings = Selling::query()
            ->with('paymentMethod')
            ->where('cash_drawer_id', $cashDrawer->id)
            ->isPaid()
            ->get();

        $payments = $sellings->reject(fn (Selling $selling): bool => $this->isDelivery($selling));
        $delivery = $sellings->filter(fn (Selling $selling): bool => $this->isDelivery($selling));

        $methods = $payments
            ->groupBy('payment_method_id')
            ->map(function (Collection $group): array {
                /** @var ?PaymentMethod $method */
                $method = $group->first()->paymentMethod;
                $total = $group->sum(fn (Selling $selling): float => $this->received($selling));

                return [
                    'payment_method_id' => $method?->id,
                    'name' => $method?->name,
                    'is_cash' => $this->isCash($method),
                    'count' => $group->count(),
                    'total' => $total,
                    'gross' => $total,
                    'fee' => 0.0,
                    'net' => $total,
                ];
            })
            ->values();

        $channels = $delivery
            ->groupBy(fn (Selling $selling): string => $selling->channel?->value ?? SalesChannel::Direct->value)
            ->map(function (Collection $group, string $channel): array {
                $case = SalesChannel::tryFrom($channel);
                $gross = $group->sum(fn (Selling $selling): float => $this->received($selling));
                $fee = $group->sum(fn (Selling $selling): float => (float) ($selling->fee ?? 0));

                return [
                    'channel' => $channel,
                    'name' => $case?->label() ?? $channel,
                    'count' => $group->count(),
                    'total' => $gross,
                    'gross' => $gross,
                    'fee' => $fee,
                    'net' => $gross - $fee,
                ];
            })
            ->values();

        $cashMethods = $methods->where('is_cash', true)->values();
        $nonCash = $methods->where('is_cash', false)->values()->concat($channels)->values();

        $movements = $cashDrawer->movements()->with('createdBy')->oldest()->get();
        $cashIn = (float) $movements->where('type', CashMovementType::In)->sum('amount');
        $cashOut = (float) $movements->where('type', CashMovementType::Out)->sum('amount');

        $openingCash = (float) $cashDrawer->cash;
        $cashSales = (float) $cashMethods->sum('total');
        $expectedCash = $openingCash + $cashSales + $cashIn - $cashOut;
        $countedCash = $cashDrawer->counted_cash !== null ? (float) $cashDrawer->counted_cash : null;

        return [
            'id' => $cashDrawer->id,
            'opened_at' => $cashDrawer->created_at,
            'closed_at' => $cashDrawer->closed_at,
            'opened_by' => $cashDrawer->openedBy?->only(['id', 'name']),
            'closed_by' => $cashDrawer->closedBy?->only(['id', 'name']),
            'opening_cash' => $openingCash,
            'cash_sales' => $cashSales,
            'cash_in' => $cashIn,
            'cash_out' => $cashOut,
            'expected_cash' => $expectedCash,
            'counted_cash' => $countedCash,
            'difference' => $countedCash !== null ? $countedCash - $expectedCash : null,
            'sales_count' => $sellings->count(),
            'sales_total' => (float) $methods->sum('total') + (float) $channels->sum('total'),
            'cash_methods' => $cashMethods->all(),
            'non_cash' => $nonCash->all(),
            'payment_methods' => $methods->all(),
            'channels' => $channels->all(),
            'movements' => $movements->map(fn (CashMovement $movement): array => [
                'id' => $movement->id,
                'type' => $movement->type->value,
                'amount' => $movement->amount,
                'reason' => $movement->reason,
                'client_reference' => $movement->client_reference,
                'created_by' => $movement->createdBy?->only(['id', 'name']),
                'created_at' => $movement->created_at,
            ])->all(),
        ];
    }

    /**
     * Record cash put in or taken out of the till. The drawer is re-read under
     * a lock through the company scope, so a shift closed meanwhile, or another
     * company's drawer, is refused instead of receiving the movement.
     *
     * A client reference (the offline till's id) makes it idempotent: the movement already
     * stored with it is returned (wasRecentlyCreated false), even when the shift has closed since.
     * The till's time is kept as created_at, never before the shift opened nor in the future.
     *
     * @param  array{type?: mixed, amount?: mixed, reason?: mixed}  $data
     *
     * @throws ValidationException
     */
    public function recordMovement(CashDrawer $cashDrawer, array $data, ?string $clientReference = null, ?CarbonInterface $createdAt = null): CashMovement
    {
        $data = Validator::make($data, [
            'type' => ['required', Rule::enum(CashMovementType::class)],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'max:255'],
        ])->validate();

        return DB::transaction(function () use ($cashDrawer, $data, $clientReference, $createdAt): CashMovement {
            $drawer = CashDrawer::lockForUpdate()->find($cashDrawer->id);

            if ($clientReference !== null) {
                $existing = CashMovement::query()->where('client_reference', $clientReference)->first();
                if ($existing !== null) {
                    return $existing;
                }
            }

            if ($drawer === null || $drawer->closed_at !== null || $drawer->closed_by !== null) {
                throw ValidationException::withMessages([
                    'cash_drawer' => __('Cash can only be moved while the shift is open.'),
                ]);
            }

            /** @var CashMovement $movement */
            $movement = $drawer->movements()->create(array_filter([
                'type' => $data['type'],
                'amount' => (float) $data['amount'],
                'reason' => trim($data['reason']),
                'client_reference' => $clientReference,
                'created_by' => auth()->id(),
                'created_at' => $createdAt ? $this->movedAt($drawer, $createdAt) : null,
            ], fn ($value): bool => $value !== null));

            return $movement;
        });
    }

    private function movedAt(CashDrawer $drawer, CarbonInterface $at): CarbonInterface
    {
        $now = now();
        $openedAt = $drawer->created_at;

        return match (true) {
            $at->greaterThan($now) => $now,
            $openedAt !== null && $at->lessThan($openedAt) => $openedAt,
            default => $at,
        };
    }

    /**
     * Make the open shift expect $cash from this debt payment, with a movement
     * for the difference. A payment the open shift did not count is only added
     * when $mayAdd is set and it was made in this shift; one that was counted
     * by a shift closed since changes no shift.
     */
    public function syncDebtPayment(ReceivablePayment $payment, float $cash, bool $mayAdd): void
    {
        /** @var ?CashDrawer $drawer */
        $drawer = CashDrawer::lastOpened()->first();
        if ($drawer === null) {
            return;
        }

        $counted = $drawer->movements()->where('receivable_payment_id', $payment->id)->get();
        if ($counted->isEmpty()
            && (! $mayAdd || $payment->created_at < $drawer->created_at || ! Setting::get('cash_drawer_enabled', false))) {
            return;
        }

        $difference = round($cash
            - $counted->where('type', CashMovementType::In)->sum('amount')
            + $counted->where('type', CashMovementType::Out)->sum('amount'), 2);
        if ($difference === 0.0) {
            return;
        }

        /** @var Receivable $receivable */
        $receivable = $payment->receivable;
        $this->recordMovement($drawer, [
            'type' => $difference > 0 ? CashMovementType::In->value : CashMovementType::Out->value,
            'amount' => abs($difference),
            'reason' => __('Debt payment :code', ['code' => $receivable->selling?->code]),
        ])->forceFill(['receivable_payment_id' => $payment->id])->save();
    }

    private function isDelivery(Selling $selling): bool
    {
        return $selling->channel?->isDelivery() ?? false;
    }

    private function received(Selling $selling): float
    {
        return (float) $selling->payed_money - (float) $selling->money_changes;
    }

    private function isCash(?PaymentMethod $method): bool
    {
        return $method?->type === PaymentMethod::TYPE_CASH;
    }
}
