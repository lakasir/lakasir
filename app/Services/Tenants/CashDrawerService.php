<?php

namespace App\Services\Tenants;

use App\Enums\CashMovementType;
use App\Enums\SalesChannel;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\CashMovement;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Selling;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CashDrawerService
{
    /**
     * Totals for one shift. Money is what was actually received for each paid
     * sale (payed money minus change), grouped by payment method; the cash
     * methods are what should be in the drawer on top of the opening cash.
     *
     * A delivery channel's money never reaches the till — the platform settles
     * to the bank days later — so those sales are left out of the expected cash
     * whatever payment method was picked, and listed per channel instead.
     *
     * Cash put in or taken out of the till during the shift (movements) moves
     * the expected cash too, so a paid-out parking fee does not read as short.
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

        $paymentMethods = $payments
            ->groupBy('payment_method_id')
            ->map(function (Collection $group): array {
                /** @var ?PaymentMethod $method */
                $method = $group->first()->paymentMethod;

                return [
                    'payment_method_id' => $method?->id,
                    'name' => $method?->name,
                    'is_cash' => $this->isCash($method),
                    'count' => $group->count(),
                    'total' => $group->sum(fn (Selling $selling): float => $this->received($selling)),
                ];
            })
            ->values();

        $channels = $delivery
            ->groupBy(fn (Selling $selling): string => $selling->channel?->value ?? SalesChannel::Direct->value)
            ->map(function (Collection $group, string $channel): array {
                $case = SalesChannel::tryFrom($channel);

                return [
                    'channel' => $channel,
                    'name' => $case?->label() ?? $channel,
                    'count' => $group->count(),
                    'total' => $group->sum(fn (Selling $selling): float => $this->received($selling)),
                    'fee' => $group->sum(fn (Selling $selling): float => (float) ($selling->fee ?? 0)),
                ];
            })
            ->values();

        $movements = $cashDrawer->movements()->with('createdBy')->oldest()->get();
        $cashIn = (float) $movements->where('type', CashMovementType::In)->sum('amount');
        $cashOut = (float) $movements->where('type', CashMovementType::Out)->sum('amount');

        $openingCash = (float) $cashDrawer->cash;
        $cashSales = (float) $paymentMethods->where('is_cash', true)->sum('total');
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
            'sales_total' => (float) $paymentMethods->sum('total') + (float) $channels->sum('total'),
            'payment_methods' => $paymentMethods->all(),
            'channels' => $channels->all(),
            'movements' => $movements->map(fn (CashMovement $movement): array => [
                'id' => $movement->id,
                'type' => $movement->type->value,
                'amount' => $movement->amount,
                'reason' => $movement->reason,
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
     * @param  array{type?: mixed, amount?: mixed, reason?: mixed}  $data
     *
     * @throws ValidationException
     */
    public function recordMovement(CashDrawer $cashDrawer, array $data): CashMovement
    {
        $data = Validator::make($data, [
            'type' => ['required', Rule::enum(CashMovementType::class)],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'max:255'],
        ])->validate();

        return DB::transaction(function () use ($cashDrawer, $data): CashMovement {
            $drawer = CashDrawer::lockForUpdate()->find($cashDrawer->id);

            if ($drawer === null || $drawer->closed_at !== null || $drawer->closed_by !== null) {
                throw ValidationException::withMessages([
                    'cash_drawer' => __('Cash can only be moved while the shift is open.'),
                ]);
            }

            /** @var CashMovement $movement */
            $movement = $drawer->movements()->create([
                'type' => $data['type'],
                'amount' => (float) $data['amount'],
                'reason' => trim($data['reason']),
                'created_by' => auth()->id(),
            ]);

            return $movement;
        });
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
        return $method !== null
            && $method->is_cash
            && ! $method->is_credit
            && ! $method->is_debit
            && ! $method->is_wallet;
    }
}
