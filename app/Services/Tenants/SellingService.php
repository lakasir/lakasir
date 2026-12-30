<?php

namespace App\Services\Tenants;

use App\Enums\SalesChannel;
use App\Events\RecalculateEvent;
use App\Events\SellingCreated;
use App\Features\Discount;
use App\Features\SellingTax;
use App\Models\Company;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Product;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Rules\CheckProductStock;
use App\Services\Tenants\Traits\HasNumber;
use App\Services\VoucherService;
use Closure;
use Exception;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;
use Laravel\Pennant\Feature;

class SellingService
{
    use HasNumber;

    /**
     * Persist a sale. $data must already hold the server-computed totals from
     * calculate(); the voucher's quota is only used up here, once the
     * sale is valid and inside the transaction.
     *
     * $clientReference is the id an offline till gave the sale (unique on sellings);
     * it is never read from $data, so no other caller can set it by accident.
     */
    public function create(array $data, ?string $clientReference = null): Selling
    {
        try {
            DB::beginTransaction();
            /** @var Selling $selling */
            $selling = Selling::create(Arr::only($data, [
                'date',
                'member_id',
                'customer_number',
                'payment_method_id',
                'table_id',
                'note',
                'voucher',
                'channel',
                'fee',
                'fee_percent',
                'payed_money',
                'money_changes',
                'total_price',
                'total_cost',
                'total_qty',
                'total_discount_per_item',
                'discount_price',
                'tax',
                'tax_price',
            ]));
            $selling->friend_price = (bool) ($data['friend_price'] ?? false);
            if ($clientReference !== null) {
                $selling->client_reference = $clientReference;
            }
            $selling->save();

            if (! empty($data['voucher'])) {
                // Another cashier may have taken the last one between the total
                // check and here: refuse the sale instead of giving the
                // discount without paying for it.
                $used = (new VoucherService)->applyable($data['voucher'], $data['voucher_base_price'] ?? 0)?->reduceUsed();
                if (! $used) {
                    throw ValidationException::withMessages([
                        'voucher' => __('voucher expired'),
                    ]);
                }
            }

            SellingCreated::dispatch($selling, $data);

            /** @var Collection<Product> $products */
            $products = Product::whereIn('id', $selling->sellingDetails->pluck('product_id'))->get();
            RecalculateEvent::dispatch($products, $data);

            DB::commit();

            return $selling;
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Compute every price, discount and tax of a sale on the server.
     *
     * - Line prices come from the product (or its price unit); a client price is ignored.
     * - Discounts are the line discounts plus the order discount, or the voucher
     *   discount when a valid voucher is given (the voucher replaces the order discount).
     * - Tax uses the store's default_tax when the SellingTax feature is on, and is
     *   charged on the price after discounts.
     * - For a friend price sale the client total is the final amount, tax
     *   included: the tax is taken out of it, and what the customer pays less
     *   than the subtotal is recorded as order discount.
     * - The platform fee of a delivery channel is computed on the amount due.
     *
     * total_price keeps its meaning: subtotal + tax. Amount due is
     * total_price - discount_price - total_discount_per_item.
     */
    public function calculate(array $data): array
    {
        $products = [];
        $subtotal = 0.0;
        $totalDiscountPerItem = 0.0;
        $totalCost = 0.0;

        $catalog = $this->catalog($data['products'] ?? []);

        foreach ($data['products'] ?? [] as $line) {
            $product = $catalog->product((int) $line['product_id']);
            $qty = (float) $line['qty'];
            $priceUnit = $catalog->priceUnit(empty($line['price_unit_id']) ? null : (int) $line['price_unit_id']);

            $price = $priceUnit
                ? (float) $priceUnit->selling_price * $qty
                : (float) $product->selling_price * $qty;
            $baseQty = $priceUnit ? (float) $priceUnit->stock * $qty : $qty;
            $discount = (float) ($line['discount_price'] ?? 0);

            $products[] = array_filter([
                'product_id' => $product->id,
                'qty' => $line['qty'],
                'price' => $price,
                'discount_price' => $discount,
                'price_unit_id' => $priceUnit?->id,
                'note' => $line['note'] ?? null,
            ], fn ($value) => $value !== null);

            $subtotal += $price;
            $totalDiscountPerItem += $discount;
            $totalCost += (float) $product->initial_price * $baseQty;
        }

        $discountPrice = (float) ($data['discount_price'] ?? 0);
        $voucherBasePrice = $subtotal - $totalDiscountPerItem;
        $voucherApplied = false;
        if (! empty($data['voucher'])) {
            $voucher = (new VoucherService)->applyable($data['voucher'], $voucherBasePrice);
            if ($voucher) {
                // Capped at the cart, exactly as /voucher/check caps it: a flat
                // voucher larger than the cart must give the same answer in both
                // places instead of passing the check and failing the sale.
                $discountPrice = min($voucher->calculate(), $voucherBasePrice);
                $voucherApplied = true;
            }
        }

        $taxRate = Feature::active(SellingTax::class) ? (float) Setting::get('default_tax', 0) : 0.0;
        $taxable = max(0, $subtotal - $totalDiscountPerItem - $discountPrice);
        $taxPrice = round($taxable * $taxRate / 100, 2);
        $totalPrice = $subtotal + $taxPrice;
        $amountDue = $taxable + $taxPrice;
        $normalAmountDue = $amountDue;
        $orderDiscount = $discountPrice;

        $friendPrice = (bool) ($data['friend_price'] ?? false);
        if ($friendPrice && isset($data['total_price']) && is_numeric($data['total_price'])) {
            $amountDue = (float) $data['total_price'];
            $taxPrice = round($amountDue * $taxRate / (100 + $taxRate), 2);
            $totalPrice = $subtotal + $taxPrice;
            $discountPrice = round($totalPrice - $totalDiscountPerItem - $amountDue, 2);
        }

        $payedMoney = (float) ($data['payed_money'] ?? 0);
        $paymentMethodId = $data['payment_method_id'];

        $channel = $data['channel'] ?? null;
        $channel = $channel === null || $channel === '' ? SalesChannel::Direct->value : $channel;
        $channelCase = SalesChannel::tryFrom((string) $channel);
        $delivery = $channelCase?->isDelivery() ?? false;
        $feeSettings = app(ChannelFeeSettings::class);

        if (! $delivery || ! $channelCase) {
            $fee = 0.0;
            $feePercent = 0.0;
        } else {
            $feePercent = $feeSettings->percent($channelCase);
            $fee = $feeSettings->feeFor($channelCase, $amountDue);
        }
        $paymentMethod = $this->paymentMethod($paymentMethodId);

        return [
            'products' => $products,
            'subtotal' => $subtotal,
            'total_discount_per_item' => $totalDiscountPerItem,
            'discount_price' => $discountPrice,
            'order_discount' => $orderDiscount,
            'voucher_applied' => $voucherApplied,
            'voucher_base_price' => $voucherBasePrice,
            'tax' => $taxRate,
            'tax_price' => $taxPrice,
            'total_price' => $totalPrice,
            'total_cost' => $totalCost,
            'total_qty' => collect($products)->sum('qty'),
            'normal_amount_due' => $normalAmountDue,
            'amount_due' => $amountDue,
            'payed_money' => $payedMoney,
            'money_changes' => $paymentMethod?->is_credit ? 0 : $payedMoney - $amountDue,
            'payment_method_id' => $paymentMethodId,
            'friend_price' => $friendPrice,
            'channel' => $channel,
            'fee' => $fee,
            'fee_percent' => $feePercent,
        ];
    }

    /**
     * The one checkout entry point for callers that are not an HTTP request (the web cashier).
     * It runs the same rules and total checks as the API (TransactionSellingStoreRequest)
     * and stores the sale. The cashier is the authenticated user (see SellingObserver).
     * An offline till passes the sale's $clientReference so a replay is stored once.
     *
     * @throws ValidationException
     */
    public function checkout(array $input, ?string $clientReference = null): Selling
    {
        $this->ensureCashDrawerIsOpen();

        $totals = null;
        $validator = Validator::make($input, $this->rules($input));
        $validator->after(function (ValidatorContract $validator) use ($input, &$totals): void {
            $totals = $this->validateTotals($validator, $input);
        });

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $this->create(array_merge($input, $totals ?? $this->calculate($input)), $clientReference);
    }

    /**
     * A sale cannot be made while the cash drawer is enabled but not opened.
     *
     * @throws ValidationException
     */
    public function ensureCashDrawerIsOpen(): void
    {
        if (Setting::get('cash_drawer_enabled', false) && ! CashDrawer::lastOpened()->exists()) {
            throw ValidationException::withMessages([
                'cash_drawer' => 'Cash drawer is not opened',
            ]);
        }
    }

    /**
     * The checkout input rules shared by the API and the web cashier.
     *
     * A credit sale (a payment method with is_credit) becomes a receivable, which
     * belongs to a member and has a due date, so both are required for it.
     *
     * $replay is for a sale the till already took: its payment method or table
     * may have been deleted since.
     */
    public function rules(array $input, bool $replay = false): array
    {
        $isCredit = (bool) $this->paymentMethod($input['payment_method_id'] ?? null)?->is_credit;

        return [
            'channel' => ['nullable', Rule::in(array_column(SalesChannel::cases(), 'value'))],
            'payment_method_id' => [
                'required',
                $this->inCurrentShop('payment_methods', withDeleted: $replay),
                function (string $attribute, mixed $value, Closure $fail) use ($input): void {
                    $channel = SalesChannel::tryFrom((string) ($input['channel'] ?? '')) ?? SalesChannel::Direct;
                    $method = $this->paymentMethod($value);

                    if ($method && ! $method->isAvailableToChannel($channel)) {
                        $fail(__('This payment method is not available for this sales channel.'));
                    }
                },
            ],
            'member_id' => [Rule::requiredIf($isCredit), 'nullable', $this->inCurrentShop('members')],
            'table_id' => ['nullable', $this->inCurrentShop('tables', withDeleted: $replay)],
            'due_date' => [Rule::requiredIf($isCredit), 'nullable', 'date'],
            'payed_money' => ['nullable', 'numeric', 'min:0'],
            'friend_price' => ['required', 'boolean'],
            'total_price' => ['required_if:friend_price,true', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'required_if:friend_price,true'],
            'discount_price' => ['nullable', 'numeric', 'min:0'],
            'voucher' => ['nullable', 'string'],
            'expected_total' => ['nullable', 'numeric'],
            'products' => ['required', 'array', 'min:1'],
            'products.*.product_id' => ['required', $this->inCurrentShop('products', withDeleted: false)],
            'products.*.qty' => ['required', 'numeric', 'min:1', new CheckProductStock],
            'products.*.discount_price' => ['nullable', 'numeric', 'min:0'],
            'products.*.price_unit_id' => ['nullable', $this->inCurrentShop('price_units')],
            'products.*.note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * The checks that need the server totals, run after rules() pass. Adds its errors to
     * the validator and returns the totals, or null when the input shape is invalid.
     */
    public function validateTotals(ValidatorContract $validator, array $input): ?array
    {
        if ($validator->errors()->isNotEmpty()) {
            return null;
        }

        $this->validatePriceUnits($validator, $input);
        $this->validateDiscountsAllowed($validator, $input);
        if ($validator->errors()->isNotEmpty()) {
            return null;
        }

        $totals = $this->calculate($input);

        foreach ($totals['products'] as $i => $line) {
            if ($line['discount_price'] > $line['price']) {
                $validator->errors()->add("products.$i.discount_price", __('The discount cannot be more than the line price.'));
            }
        }

        if (! empty($input['voucher']) && ! $totals['voucher_applied']) {
            $validator->errors()->add('voucher', __('voucher expired'));
        }

        if ($totals['subtotal'] < $totals['total_discount_per_item'] + $totals['discount_price'] && ! $totals['friend_price']) {
            $validator->errors()->add('discount_price', __('The discount cannot be more than the subtotal.'));
        }

        if ($totals['friend_price']) {
            $this->validateFriendPrice($validator, $input, $totals);
        }

        if (! $this->paymentMethod($totals['payment_method_id'])?->is_credit && $totals['payed_money'] < $totals['amount_due']) {
            $validator->errors()->add('payed_money', __('validation.gte.numeric', [
                'attribute' => 'payed money',
                'value' => $totals['amount_due'],
            ]));
        }

        $expectedTotal = $input['expected_total'] ?? null;
        if ($expectedTotal !== null && $expectedTotal !== '' && abs((float) $expectedTotal - $totals['amount_due']) > 0.009) {
            $validator->errors()->add('expected_total', __('The total does not match the server total.'));
        }

        return $totals;
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    private function batchCost(array $lines): float
    {
        $catalog = $this->catalog($lines);
        $stockService = app(StockService::class);

        return collect($lines)
            ->groupBy('product_id')
            ->map(fn ($group, $productId): float => $stockService->costOf(
                $catalog->product((int) $productId),
                (float) $group->sum(fn (array $line): float => (float) $line['qty']
                    * (float) ($catalog->priceUnit($line['price_unit_id'] ?? null)?->stock ?? 1)),
            ))
            ->sum();
    }

    /**
     * The cart's products and price units, one query per table for the whole
     * sale. Shared with the rule and the detail writer through the container.
     *
     * @param  array<int, array<string, mixed>>  $lines
     */
    private function catalog(array $lines): CheckoutProducts
    {
        /** @var CheckoutProducts $catalog */
        $catalog = app(CheckoutProducts::class);
        $catalog->loadProducts($lines);

        return $catalog;
    }

    /**
     * The plain `exists` rule reads the table without the company scope, so an
     * id of another shop would pass. It also ignores soft deletes, so a table
     * that has them says whether a deleted row is still accepted.
     */
    private function inCurrentShop(string $table, bool $withDeleted = true): Exists
    {
        $rule = Rule::exists($table, 'id')->where('company_id', Company::currentId());

        return $withDeleted ? $rule : $rule->withoutTrashed();
    }

    private function paymentMethod(mixed $id): ?PaymentMethod
    {
        return $id && is_scalar($id) ? PaymentMethod::withTrashed()->find($id) : null;
    }

    private function validatePriceUnits(ValidatorContract $validator, array $input): void
    {
        foreach ($input['products'] ?? [] as $i => $line) {
            if (empty($line['price_unit_id'])) {
                continue;
            }

            $catalog = $this->catalog($input['products']);
            $priceUnit = $catalog->priceUnit((int) $line['price_unit_id']);

            if ((int) $priceUnit?->product_id !== (int) $line['product_id']) {
                $validator->errors()->add("products.$i.price_unit_id", __('The price unit does not belong to this product.'));
            } elseif ((float) $priceUnit->stock <= 0 && $catalog->product((int) $line['product_id'])?->tracksStock()) {
                $validator->errors()->add("products.$i.price_unit_id", __('The amount in a price unit must be more than zero.'));
            }
        }
    }

    private function validateDiscountsAllowed(ValidatorContract $validator, array $input): void
    {
        if (Feature::active(Discount::class)) {
            return;
        }

        if ((float) ($input['discount_price'] ?? 0) > 0) {
            $validator->errors()->add('discount_price', __('Discounts are turned off for this store.'));
        }

        foreach ($input['products'] ?? [] as $i => $line) {
            if ((float) ($line['discount_price'] ?? 0) > 0) {
                $validator->errors()->add("products.$i.discount_price", __('Discounts are turned off for this store.'));
            }
        }
    }

    private function validateFriendPrice(ValidatorContract $validator, array $input, array $totals): void
    {
        $customTotal = (float) ($input['total_price'] ?? 0);

        if ($reason = $this->friendPriceRefusal($customTotal, $totals)) {
            $validator->errors()->add('total_price', $reason);
        }
    }

    /**
     * Why the signed-in user may not charge this friend price, or null. Below
     * the cost it needs its own permission; the refusal says nothing about the
     * cost, because the user may not be allowed to see it.
     *
     * @param  array<string, mixed>  $totals  from calculate()
     */
    public function friendPriceRefusal(float $customTotal, array $totals): ?string
    {
        return match (true) {
            $customTotal > (float) $totals['normal_amount_due'] => __('A friend price cannot be more than the normal total.'),
            ! auth()->user()?->can('use friend price below cost')
                && round($customTotal - (float) $totals['tax_price'], 2) < round($this->batchCost($totals['products']), 2) => __('You are not allowed to charge this custom total.'),
            default => null,
        };
    }
}
