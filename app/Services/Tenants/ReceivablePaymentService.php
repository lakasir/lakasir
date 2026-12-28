<?php

namespace App\Services\Tenants;

use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Receivable;
use App\Models\Tenants\ReceivablePayment;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReceivablePaymentService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Receivable $receivable, array $data): Receivable
    {
        return $this->change($receivable, function (Receivable $receivable) use ($data): float {
            /** @var ReceivablePayment $payment */
            $payment = $receivable->receivablePayments()->create(array_merge($data, [
                'user_id' => auth()->id(),
                'last_receivable' => $receivable->rest_receivable,
            ]));
            $this->cashDrawers()->syncDebtPayment($payment, $this->cashAmount($payment), true);

            return $receivable->rest_receivable - (float) $data['amount'];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ReceivablePayment $receivablePayment, array $data): Receivable
    {
        return $this->change($receivablePayment->receivable, function (Receivable $receivable) use ($receivablePayment, $data): float {
            $receivablePayment->refresh();
            $lastReceivable = $receivable->rest_receivable + $receivablePayment->amount;
            $wasCash = $this->cashAmount($receivablePayment) > 0;
            $receivablePayment->update(array_merge($data, [
                'user_id' => auth()->id(),
                'last_receivable' => $lastReceivable,
            ]));
            $this->cashDrawers()->syncDebtPayment($receivablePayment, $this->cashAmount($receivablePayment), ! $wasCash);

            return $lastReceivable - (float) $receivablePayment->amount;
        });
    }

    public function destroy(ReceivablePayment $receivablePayment): void
    {
        $this->change($receivablePayment->receivable, function (Receivable $receivable) use ($receivablePayment): float {
            $receivablePayment->refresh()->delete();
            $this->cashDrawers()->syncDebtPayment($receivablePayment, 0, false);

            return $receivable->rest_receivable + $receivablePayment->amount;
        });
    }

    /**
     * Run a payment change against the debt as it is now and store the rest it
     * returns. The debt is paid off when nothing is left, less than a cent
     * included, because amounts are floats. A change that takes the rest below
     * zero is refused; a debt that is already below zero can still be corrected.
     *
     * @param  Closure(Receivable): float  $callback
     */
    private function change(Receivable $receivable, Closure $callback): Receivable
    {
        return DB::transaction(function () use ($receivable, $callback): Receivable {
            $locked = Receivable::whereKey($receivable->getKey())->lockForUpdate()->firstOrFail();
            $rest = round($callback($locked), 2);
            if ($rest < 0 && $rest < $locked->rest_receivable) {
                throw ValidationException::withMessages([
                    'amount' => __('The payment cannot be more than what is still owed.'),
                ]);
            }
            $locked->rest_receivable = $rest;
            $locked->status = $locked->rest_receivable <= 0;
            $locked->last_billing_date = $locked->receivablePayments()->max('date');
            $locked->save();

            return $receivable->setRawAttributes($locked->getAttributes(), true);
        });
    }

    private function cashAmount(ReceivablePayment $payment): float
    {
        $method = PaymentMethod::withTrashed()->find($payment->payment_method_id);

        return $method?->type === PaymentMethod::TYPE_CASH ? (float) $payment->amount : 0.0;
    }

    private function cashDrawers(): CashDrawerService
    {
        return app(CashDrawerService::class);
    }
}
