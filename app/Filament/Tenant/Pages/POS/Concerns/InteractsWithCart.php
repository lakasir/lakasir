<?php

namespace App\Filament\Tenant\Pages\POS\Concerns;

use App\Enums\SalesChannel;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\PriceUnit;
use App\Models\Tenants\Product;
use App\Services\Tenants\SellingService;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;

/**
 * The cart lines and the server totals. Shared by every area of the POS page.
 *
 * Lines live in cart_items (one per product for the signed-in cashier), so a
 * reload or a killed phone tab keeps the cart, as in v1. The order-level
 * fields (member, discount, voucher, friend price, note) live in $order.
 *
 * Totals are always SellingService::calculate() over checkoutInput(); nothing
 * is re-derived in PHP or JS here.
 */
trait InteractsWithCart
{
    /**
     * Order-level input. EditsOrder changes it; TakesPayment adds the payment
     * fields on top in checkoutInput().
     *
     * @var array{member_id: ?int, table_id: ?int, discount_price: float|int|string|null, voucher: ?string, note: ?string, friend_price: bool, custom_total: float|int|string|null, friend_reason: ?string, channel: string, fee_percent: float|int|string|null, fee_fixed: float|int|string|null}
     */
    public array $order = [
        'member_id' => null,
        'table_id' => null,
        'discount_price' => 0,
        'voucher' => null,
        'note' => null,
        'friend_price' => false,
        'custom_total' => null,
        'friend_reason' => null,
        'channel' => SalesChannel::Direct->value,
        'fee_percent' => 0,
        'fee_fixed' => null,
    ];

    /**
     * The signed-in cashier's cart lines, newest first, with product and price unit.
     *
     * @return Collection<int, CartItem>
     */
    #[Computed]
    public function cartLines(): Collection
    {
        return CartItem::query()
            ->with(['product.priceUnits', 'priceUnit'])
            ->cashier()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    #[Computed]
    public function cartCount(): float
    {
        return (float) $this->cartLines->sum('qty');
    }

    /**
     * SellingService::calculate() over the current cart and order. Empty cart → zeros.
     *
     * @return array<string, mixed>
     */
    #[Computed]
    public function totals(): array
    {
        if ($this->cartLines->isEmpty()) {
            return [
                'products' => [],
                'subtotal' => 0.0,
                'total_discount_per_item' => 0.0,
                'discount_price' => 0.0,
                'voucher_applied' => false,
                'voucher_base_price' => 0.0,
                'tax' => 0.0,
                'tax_price' => 0.0,
                'total_price' => 0.0,
                'total_cost' => 0.0,
                'total_qty' => 0,
                'normal_amount_due' => 0.0,
                'amount_due' => 0.0,
                'payed_money' => 0.0,
                'money_changes' => 0.0,
                'payment_method_id' => null,
                'friend_price' => false,
                'channel' => SalesChannel::Direct->value,
                'fee' => 0.0,
                'fee_percent' => 0.0,
            ];
        }

        return app(SellingService::class)->calculate($this->checkoutInput());
    }

    /**
     * The SellingService::checkout() input for this cart and order, with the
     * payment fields merged on top.
     *
     * The friend price reason goes into the sale note ("reason — order note"),
     * as the mobile app does, because the server requires `note` for it.
     *
     * @param  array<string, mixed>  $payment  payment_method_id, payed_money, due_date, expected_total …
     * @return array<string, mixed>
     */
    public function checkoutInput(array $payment = []): array
    {
        $order = $this->order;
        $friend = (bool) ($order['friend_price'] ?? false);
        $note = trim((string) ($order['note'] ?? ''));
        if ($friend) {
            $reason = trim((string) ($order['friend_reason'] ?? ''));
            $note = $note !== '' ? $reason.' — '.$note : $reason;
        }

        $input = [
            'products' => $this->cartLines->map(fn (CartItem $line): array => array_filter([
                'product_id' => $line->product_id,
                'qty' => (float) $line->qty,
                'discount_price' => (float) ($line->discount_price ?? 0),
                'price_unit_id' => $line->price_unit_id,
                'note' => $line->note !== null && $line->note !== '' ? $line->note : null,
            ], fn ($value) => $value !== null))->values()->all(),
            'member_id' => $order['member_id'] ?: null,
            'table_id' => ($order['table_id'] ?? null) ?: null,
            'discount_price' => empty($order['voucher']) ? $this->money($order['discount_price'] ?? 0) : 0,
            'voucher' => ($order['voucher'] ?? '') !== '' ? $order['voucher'] : null,
            'note' => $note !== '' ? $note : null,
            'friend_price' => $friend,
            'channel' => $order['channel'] ?? SalesChannel::Direct->value,
            'fee_percent' => $this->money($order['fee_percent'] ?? 0),
            'fee_fixed' => filled($order['fee_fixed'] ?? null) ? $this->money($order['fee_fixed']) : null,
            'payment_method_id' => null,
        ];

        if ($input['fee_fixed'] === null) {
            unset($input['fee_fixed']);
        }

        if ($friend) {
            $input['total_price'] = $this->money($order['custom_total'] ?? 0);
        }

        return array_merge($input, $payment);
    }

    /**
     * Add qty of a product (one line per product; adding again adds qty).
     * A non-empty note replaces the line note; a given discount replaces the line discount.
     */
    public function addProduct(int $productId, float $qty = 1, ?string $note = null, ?float $discount = null, ?int $priceUnitId = null): bool
    {
        $product = Product::query()->withAvailableStock()->with('priceUnits')->find($productId);
        if (! $product) {
            $this->toast(__('Product not found'), 'danger');

            return false;
        }

        $priceUnit = $priceUnitId !== null ? $product->priceUnits->firstWhere('id', $priceUnitId) : null;
        if ($priceUnitId !== null && ! $priceUnit) {
            $this->toast(__('Price unit not found'), 'danger');

            return false;
        }

        $line = CartItem::query()->cashier()->with('priceUnit')->where('product_id', $productId)->first();
        $newQty = (float) ($line?->qty ?? 0) + $qty;

        if (! $this->isSellableQty($newQty) || ! $this->hasStockFor($product, $newQty, $priceUnit ?? $line?->priceUnit)) {
            return false;
        }

        $line ??= new CartItem([
            'product_id' => $productId,
            'user_id' => Filament::auth()->id(),
        ]);
        $line->qty = $newQty;
        if ($priceUnit) {
            $line->price_unit_id = $priceUnit->getKey();
        }
        $line->price = (float) ($priceUnit?->selling_price ?? $product->selling_price) * $newQty;
        if ($note !== null && trim($note) !== '') {
            $line->note = trim($note);
        }
        if ($discount !== null) {
            $line->discount_price = max(0, $discount);
        }
        $line->save();

        $this->cartChanged();

        return true;
    }

    /** Set a line's qty; 0 or less removes it. */
    public function setLineQty(int $cartItemId, float $qty): void
    {
        $line = $this->findLine($cartItemId);
        if (! $line) {
            return;
        }

        if ($qty <= 0) {
            $this->removeLine($cartItemId);

            return;
        }

        if (! $this->isSellableQty($qty) || ! $this->hasStockFor($line->product, $qty, $line->priceUnit)) {
            unset($this->cartLines); // re-render the line with its saved qty

            return;
        }

        /** @var Product $product */
        $product = $line->product;
        $line->qty = $qty;
        $line->price = (float) $product->selling_price * $qty;
        $line->save();

        $this->cartChanged();
    }

    public function incrementLine(int $cartItemId): void
    {
        $line = $this->findLine($cartItemId);
        if ($line) {
            $this->setLineQty($cartItemId, (float) $line->qty + 1);
        }
    }

    public function decrementLine(int $cartItemId): void
    {
        $line = $this->findLine($cartItemId);
        if ($line) {
            $this->setLineQty($cartItemId, (float) $line->qty - 1);
        }
    }

    /** Change a line's discount and note. Validation of the amount is the server's (shown inline). */
    public function updateLine(int $cartItemId, float|int|string|null $discount, ?string $note): void
    {
        $line = $this->findLine($cartItemId);
        if (! $line) {
            return;
        }

        $line->discount_price = $this->money($discount);
        $line->note = $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 255) : null;
        $line->save();

        $this->cartChanged();
    }

    /** Sell the line in one of the product's price units (null = the base unit). */
    public function setLinePriceUnit(int $cartItemId, ?int $priceUnitId): void
    {
        $line = $this->findLine($cartItemId);
        if (! $line) {
            return;
        }

        /** @var Product $product */
        $product = $line->product;
        $priceUnit = $priceUnitId !== null ? $product->priceUnits()->whereKey($priceUnitId)->first() : null;
        if ($priceUnitId !== null && ! $priceUnit) {
            return;
        }
        if (! $this->hasStockFor($product, (float) $line->qty, $priceUnit)) {
            unset($this->cartLines);

            return;
        }

        $line->price_unit_id = $priceUnitId;
        $line->save();

        $this->cartChanged();
    }

    public function removeLine(int $cartItemId): void
    {
        $this->findLine($cartItemId)?->delete();

        if (CartItem::query()->cashier()->doesntExist()) {
            // Removing the last line starts a new sale, as on mobile.
            $this->resetSale();

            return;
        }

        $this->cartChanged();
    }

    public function clearCart(): void
    {
        CartItem::query()->cashier()->delete();
        $this->resetSale();
    }

    /** Forget the order fields and the cached cart; the cart rows are not touched. */
    public function resetSale(): void
    {
        $this->order = [
            'member_id' => null,
            'table_id' => null,
            'discount_price' => 0,
            'voucher' => null,
            'note' => null,
            'friend_price' => false,
            'custom_total' => null,
            'friend_reason' => null,
            'channel' => SalesChannel::Direct->value,
            'fee_percent' => 0,
            'fee_fixed' => null,
        ];
        $this->resetErrorBag();
        unset($this->channel);
        $this->cartChanged();
    }

    /** Drop the memoised cart/totals so the next read hits the database again. */
    public function cartChanged(): void
    {
        unset($this->cartLines, $this->cartCount, $this->totals);
    }

    /**
     * An amount from an input → float ≥ 0. Inputs send plain numbers ("12500");
     * a "12,500" with comma grouping is tolerated. Empty → 0.
     */
    public function money(float|int|string|null $value): float
    {
        if (is_string($value)) {
            $value = preg_replace('/[^0-9.]/', '', str_replace(',', '', $value));
        }

        return max(0, (float) ($value ?: 0));
    }

    private function findLine(int $cartItemId): ?CartItem
    {
        return CartItem::query()->cashier()->with('product')->find($cartItemId);
    }

    /** Checkout needs every line to be at least 1 (TransactionSellingStoreRequest / SellingService: min:1). */
    private function isSellableQty(float $qty): bool
    {
        if ($qty < 1) {
            $this->toast(__('Quantity must be at least 1'), 'danger');

            return false;
        }

        return true;
    }

    /**
     * Is there stock for $qty of the product, counted like checkout's CheckProductStock: a price unit
     * multiplies the quantity into base units (2 boxes of 6 need 12).
     */
    private function hasStockFor(?Product $product, float $qty, ?PriceUnit $priceUnit = null): bool
    {
        if (! $product) {
            return false;
        }

        if (! $product->tracksStock()) {
            return true;
        }

        $available = isset($product->available_stock)
            ? (float) $product->available_stock
            : (float) Product::query()->withAvailableStock()->find($product->id)?->available_stock;

        $baseQty = $qty * (float) ($priceUnit?->stock ?? 1);

        if ($available < $baseQty) {
            $this->toast(__('Stock is out'), 'danger');

            return false;
        }

        return true;
    }
}
