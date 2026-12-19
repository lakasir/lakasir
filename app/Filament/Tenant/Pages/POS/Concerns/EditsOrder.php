<?php

namespace App\Filament\Tenant\Pages\POS\Concerns;

use App\Enums\SalesChannel;
use App\Features\Discount;
use App\Features\Member as MemberFeature;
use App\Features\Voucher as VoucherFeature;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\Member;
use App\Models\Tenants\Product;
use App\Models\Tenants\Table;
use App\Models\Tenants\Voucher;
use App\Services\Tenants\ChannelFeeSettings;
use App\Services\VoucherService;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;

/**
 * Cart UI and order-level fields: line editor, order discount, voucher, member,
 * table, friend price (custom total), order note, clear cart, inline validation.
 * Views: pos/cart/*.
 *
 * Owner: cart area. Writes $this->order (see InteractsWithCart) and the cart
 * lines through InteractsWithCart's methods. The amounts shown are always
 * $this->totals (SellingService::calculate()); nothing is re-derived here.
 */
trait EditsOrder
{
    /** Member sheet search box (name, email or code). */
    public string $memberSearch = '';

    /** Why the last voucher code was refused (shown in the voucher sheet). */
    public ?string $orderVoucherError = null;

    public function mountOrder(): void
    {
        $this->memberSearch = '';
        $this->orderVoucherError = null;
    }

    /**
     * What is wrong with the order right now, as messages for the cashier.
     * Keys: `lines.<cartItemId>`, `discount_price`, `voucher`, `custom_total`.
     * Payment refuses to start while this is non-empty.
     *
     * @return array<string, string>
     */
    public function orderIssues(): array
    {
        $lines = $this->cartLines->values();
        if ($lines->isEmpty()) {
            return [];
        }

        $totals = $this->totals;
        $issues = [];

        foreach ($totals['products'] as $i => $product) {
            $line = $lines->get($i);
            if ($line && (float) $product['discount_price'] > (float) $product['price']) {
                $issues['lines.'.$line->id] = __('The discount cannot be more than the line price.');
            }
        }

        $voucher = (string) ($this->order['voucher'] ?? '');
        if ($voucher !== '' && ! $totals['voucher_applied']) {
            $issues['voucher'] = app(VoucherService::class)->rejectionReason($voucher, (float) $totals['voucher_base_price'])
                ?? __('The voucher no longer applies.');
        }

        if (! $totals['friend_price']
            && (float) $totals['subtotal'] < (float) $totals['total_discount_per_item'] + (float) $totals['discount_price']) {
            $issues['discount_price'] = __('The discount cannot be more than the subtotal.');
        }

        if ($totals['friend_price']) {
            $customTotal = $this->money($this->order['custom_total'] ?? 0);
            $issue = match (true) {
                $customTotal <= 0 => __('The custom total must be more than 0.'),
                $customTotal > (float) $totals['normal_amount_due'] => __('A friend price cannot be more than the normal total.'),
                (float) $totals['total_cost'] > 0 && $customTotal < (float) $totals['total_cost'] => __('A friend price cannot be below the cost price.'),
                default => null,
            };
            if ($issue) {
                $issues['custom_total'] = $issue;
            }
        }

        return $issues;
    }

    /**
     * The line editor's Save: qty (0 removes), price unit, discount and note in one go.
     * The discount is ignored while discounts are turned off for the shop.
     * The final state is validated before anything is written, so a refused save
     * leaves the line untouched and the sheet open.
     */
    public function saveLine(
        int $cartItemId,
        float|int|string|null $qty,
        float|int|string|null $discount = null,
        ?string $note = null,
        ?int $priceUnitId = null,
    ): void {
        $line = CartItem::query()->cashier()->with('product')->find($cartItemId);
        if (! $line) {
            $this->dispatch('pos-close-sheet');

            return;
        }

        $qty = $this->money($qty);
        if ($qty <= 0) {
            $this->removeLine($cartItemId);
            $this->dispatch('pos-close-sheet');

            return;
        }

        /** @var Product $product */
        $product = $line->product;
        $priceUnit = $priceUnitId !== null ? $product->priceUnits()->whereKey($priceUnitId)->first() : null;
        if ($priceUnitId !== null && ! $priceUnit) {
            return;
        }

        if (! $this->isSellableQty($qty) || ! $this->hasStockFor($product, $qty, $priceUnit)) {
            return;
        }

        $line->price_unit_id = $priceUnit?->getKey();
        $line->qty = $qty;
        $line->price = (float) $product->selling_price * $qty;
        $line->discount_price = feature(Discount::class) ? $this->money($discount) : ($line->discount_price ?? 0);
        $line->note = $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 255) : null;
        $line->save();

        $this->cartChanged();
        $this->dispatch('pos-close-sheet');
    }

    /** Remove a line from the line editor and close it. */
    public function removeLineAndClose(int $cartItemId): void
    {
        $this->removeLine($cartItemId);
        $this->dispatch('pos-close-sheet');
    }

    /** Empty the cart (after the confirm sheet). */
    public function clearOrder(): void
    {
        $this->clearCart();
        $this->orderVoucherError = null;
        $this->dispatch('pos-close-sheet');
        $this->dispatch('pos-screen', screen: 'catalog');
    }

    /** A manual order discount. Clears a voucher (one or the other). */
    public function applyOrderDiscount(float|int|string|null $amount): void
    {
        if (! feature(Discount::class)) {
            $this->toast(__('Discounts are turned off for this store.'), 'danger');

            return;
        }

        $this->order['discount_price'] = $this->money($amount);
        $this->order['voucher'] = null;
        $this->orderVoucherError = null;
        $this->cartChanged();
        $this->dispatch('pos-close-sheet');
    }

    /**
     * Where the order came from. Switching to a direct sale clears the platform
     * fee: only a delivery channel has money kept by the platform.
     */
    public function selectChannel(string $channel): void
    {
        $case = SalesChannel::tryFrom($channel);
        if (! $case) {
            $this->toast(__('Unknown sales channel'), 'danger');

            return;
        }

        $this->order['channel'] = $case->value;
        if (! $case->isDelivery()) {
            $this->order['fee_percent'] = 0;
            $this->order['fee_fixed'] = null;
        } else {
            $settings = app(ChannelFeeSettings::class);
            $this->order['fee_percent'] = $settings->percent($case);
            $this->order['fee_fixed'] = $settings->fixed($case);
        }
        unset($this->channel);
        $this->cartChanged();
    }

    /**
     * The percentage and fixed fee the platform keeps on this order, as the
     * cashier sees them in the sheet. Only a delivery channel carries a fee;
     * the nominal is derived in SellingService::calculate().
     */
    public function applyFeePercent(float|int|string|null $percent, float|int|string|null $fixed = null): bool
    {
        if (! ($this->channel?->isDelivery() ?? false)) {
            $this->order['fee_percent'] = 0;
            $this->order['fee_fixed'] = null;
            $this->cartChanged();

            return false;
        }

        $this->order['fee_percent'] = max(0.0, min(100.0, $this->money($percent)));
        $this->order['fee_fixed'] = $fixed === null || $fixed === '' ? null : max(0.0, $this->money($fixed));
        $this->cartChanged();
        $this->dispatch('pos-close-sheet');

        return true;
    }

    /** The fee the order would carry right now, for the sheet's preview. */
    public function feePreview(float|int|string|null $percent, float|int|string|null $fixed = null): float
    {
        if (! ($this->channel?->isDelivery() ?? false)) {
            return 0.0;
        }

        return app(ChannelFeeSettings::class)->feeFor(
            $this->channel,
            (float) ($this->totals['normal_amount_due'] ?? 0),
            max(0.0, min(100.0, $this->money($percent))),
            $fixed === null || $fixed === '' ? null : max(0.0, $this->money($fixed)),
        );
    }

    /** The channel of the current order (direct when never picked). */
    #[Computed]
    public function channel(): SalesChannel
    {
        return SalesChannel::tryFrom((string) ($this->order['channel'] ?? '')) ?? SalesChannel::Direct;
    }

    /**
     * Vouchers the cart can use today (active, quota left, minimum met by the
     * subtotal after line discounts), for one-tap picking as in v1.
     *
     * @return Collection<int, Voucher>
     */
    #[Computed]
    public function availableVouchers(): Collection
    {
        if (! hasFeatureAndPermission(VoucherFeature::class) || $this->cartLines->isEmpty()) {
            return new Collection;
        }

        return Voucher::query()
            ->where('start_date', '<=', today()->format('Y-m-d'))
            ->where('expired', '>=', today()->format('Y-m-d'))
            ->where('kuota', '>', 0)
            ->where('minimal_buying', '<=', (float) $this->totals['voucher_base_price'])
            ->orderBy('code')
            ->limit(20)
            ->get();
    }

    /**
     * Check a voucher code against the cart; applied → it replaces the manual discount.
     * Refused → the reason is shown in the sheet and the order is unchanged.
     */
    public function applyVoucher(string $code): bool
    {
        if (! hasFeatureAndPermission(VoucherFeature::class)) {
            return false;
        }

        $code = trim($code);
        if ($code === '') {
            $this->orderVoucherError = __('Enter a voucher code.');

            return false;
        }

        if ($this->cartLines->isEmpty()) {
            $this->orderVoucherError = __('Add an item to the cart first.');

            return false;
        }

        $reason = app(VoucherService::class)->rejectionReason($code, (float) $this->totals['voucher_base_price']);
        if ($reason !== null) {
            $this->orderVoucherError = $reason;

            return false;
        }

        $this->order['voucher'] = $code;
        $this->order['discount_price'] = 0;
        $this->orderVoucherError = null;
        $this->cartChanged();
        $this->dispatch('pos-close-sheet');

        return true;
    }

    public function removeVoucher(): void
    {
        $this->order['voucher'] = null;
        $this->orderVoucherError = null;
        $this->cartChanged();
    }

    /**
     * Members matching the search (name, email or code), at most 20.
     *
     * @return Collection<int, Member>
     */
    #[Computed]
    public function memberResults(): Collection
    {
        if (! hasFeatureAndPermission(MemberFeature::class, 'read member')) {
            return new Collection;
        }

        $search = trim($this->memberSearch);

        return Member::query()
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            }))
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'code', 'email']);
    }

    /** The member attached to the order, if any. */
    #[Computed]
    public function orderMember(): ?Member
    {
        $id = $this->order['member_id'] ?? null;

        return $id ? Member::find($id) : null;
    }

    public function selectMember(int $memberId): void
    {
        if (! hasFeatureAndPermission(MemberFeature::class, 'read member')) {
            return;
        }

        if (! Member::query()->whereKey($memberId)->exists()) {
            $this->toast(__('Member not found'), 'danger');

            return;
        }

        $this->order['member_id'] = $memberId;
        unset($this->orderMember);
        $this->cartChanged();
        $this->dispatch('pos-close-sheet');
        $this->dispatch('pos-member-selected', memberId: $memberId);
    }

    public function clearMember(): void
    {
        $this->order['member_id'] = null;
        unset($this->orderMember);
        $this->cartChanged();
    }

    /**
     * The shop's tables (empty → the table row is hidden).
     *
     * @return Collection<int, Table>
     */
    #[Computed]
    public function orderTables(): Collection
    {
        return Table::query()->orderBy('number')->get(['id', 'number']);
    }

    public function selectTable(?int $tableId): void
    {
        if ($tableId !== null && ! Table::query()->whereKey($tableId)->exists()) {
            return;
        }

        $this->order['table_id'] = $tableId;
        $this->dispatch('pos-close-sheet');
    }

    /**
     * Friend price: the cashier charges a custom total, with a reason.
     * Must be more than 0 and at most the normal amount due; errors show inline.
     */
    public function applyCustomTotal(float|int|string|null $amount, ?string $reason): bool
    {
        $this->resetErrorBag(['custom_total', 'friend_reason']);

        if (! can('use friend price')) {
            $this->toast(__('You are not allowed to use a friend price.'), 'danger');

            return false;
        }

        $value = $this->money($amount);
        $reason = trim((string) $reason);
        $normal = (float) $this->totals['normal_amount_due'];

        if ($value <= 0) {
            $this->addError('custom_total', __('The custom total must be more than 0.'));
        } elseif ($value > $normal) {
            $this->addError('custom_total', __('A friend price cannot be more than the normal total.'));
        }

        if ($reason === '') {
            $this->addError('friend_reason', __('Enter a reason for the custom total.'));
        } elseif (mb_strlen($reason) > 255) {
            $this->addError('friend_reason', __('The reason may not be longer than 255 characters.'));
        }

        if ($this->getErrorBag()->hasAny(['custom_total', 'friend_reason'])) {
            return false;
        }

        $this->order['friend_price'] = true;
        $this->order['custom_total'] = $value;
        $this->order['friend_reason'] = $reason;
        $this->cartChanged();
        $this->dispatch('pos-close-sheet');

        return true;
    }

    public function clearCustomTotal(): void
    {
        $this->order['friend_price'] = false;
        $this->order['custom_total'] = null;
        $this->order['friend_reason'] = null;
        $this->resetErrorBag(['custom_total', 'friend_reason']);
        $this->cartChanged();
        $this->dispatch('pos-close-sheet');
    }

    public function saveOrderNote(?string $note): void
    {
        $note = trim((string) $note);
        $this->order['note'] = $note !== '' ? mb_substr($note, 0, 255) : null;
        $this->cartChanged();
        $this->dispatch('pos-close-sheet');
    }

    public function updatedMemberSearch(): void
    {
        unset($this->memberResults);
    }
}
