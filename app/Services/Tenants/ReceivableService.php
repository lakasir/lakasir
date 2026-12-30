<?php

namespace App\Services\Tenants;

use App\Models\Tenants\Product;
use App\Models\Tenants\Profile;
use App\Models\Tenants\Receivable;
use App\Models\Tenants\ReceivableItem;
use App\Models\Tenants\Selling;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class ReceivableService
{
    public function __construct(private ReceivablePaymentService $payments) {}

    public function create(Selling $selling, array $data = [])
    {
        $owed = round($selling->grand_total_price, 2);
        if (round((float) $selling->payed_money, 2) > $owed) {
            throw ValidationException::withMessages([
                'payed_money' => __('The payment cannot be more than what is still owed.'),
            ]);
        }

        $receivable = new Receivable;
        $receivable->fill([
            'total_receivable' => $owed,
            'rest_receivable' => $owed,
            'status' => $owed <= 0,
            'due_date' => $data['due_date'] ?? now(Profile::currentTimezone())->addWeek(2)->toDateString(),
        ]);
        $receivable->selling()->associate($selling);
        $receivable->member()->associate($selling->member);
        $receivable->save();

        collect($data['products'])->each(function ($item) use ($receivable) {
            $receivableItem = new ReceivableItem;
            $receivableItem->fill([
                'price' => $item['price'] / $item['qty'],
                'subtotal' => $item['price'] - ($item['discount_price'] ?? 0),
                'amount' => $item['qty'],
            ]);
            $receivableItem->product()->associate(Product::find($item['product_id']));
            $receivableItem->receivable()->associate($receivable);
            $receivableItem->save();
        });

        if ($selling->payed_money != 0) {
            $this->payments->create($receivable, [
                'payment_method_id' => $selling->payment_method_id,
                'amount' => $selling->payed_money,
                'date' => Carbon::parse($selling->date, 'UTC')->setTimezone(Profile::currentTimezone())->toDateString(),
            ]);
        }
    }
}
