<?php

namespace App\Services\MobileApp\Pos;

use App\Enums\SalesChannel;
use App\Features\Discount;
use App\Features\Member as MemberFeature;
use App\Features\Voucher as VoucherFeature;
use App\Livewire\App\Support\Access;
use App\Models\Company;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\Member;
use App\Models\Tenants\PriceUnit;
use App\Models\Tenants\Product;
use App\Models\Tenants\Table;
use App\Models\Tenants\Voucher;
use App\Services\Tenants\SellingService;
use App\Services\VoucherService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The mobile POS cart: the same rules as POS v2 (InteractsWithCart + EditsOrder)
 * without Livewire state, so every screen (catalog, cart, payment) reads one cart.
 *
 * Lines are cart_items rows of the signed-in cashier (they survive navigation and
 * reloads). The order-level fields (member, table, discount, voucher, friend price,
 * note, channel) live in the session, one order per company and cashier.
 * Totals are always SellingService::calculate() over checkoutInput().
 */
class PosCart
{
    public const DEFAULT_ORDER = [
        'member_id' => null,
        'table_id' => null,
        'discount_price' => 0,
        'voucher' => null,
        'note' => null,
        'friend_price' => false,
        'custom_total' => null,
        'friend_reason' => null,
        'channel' => 'direct',
    ];

    private ?Collection $lines = null;

    private ?array $totals = null;

    public static function sessionKey(): string
    {
        return 'app.pos.order.'.Company::currentId().'.'.auth()->id();
    }

    /**
     * @return array{member_id: ?int, table_id: ?int, discount_price: float|int, voucher: ?string, note: ?string, friend_price: bool, custom_total: float|int|null, friend_reason: ?string, channel: string}
     */
    public function order(): array
    {
        return array_merge(self::DEFAULT_ORDER, (array) session()->get(self::sessionKey(), []));
    }

    public function putOrder(array $changes): void
    {
        session()->put(self::sessionKey(), array_merge($this->order(), array_intersect_key($changes, self::DEFAULT_ORDER)));
        $this->forget();
    }

    public function resetOrder(): void
    {
        session()->forget(self::sessionKey());
        $this->forget();
    }

    /**
     * @return Collection<int, CartItem>
     */
    public function lines(): Collection
    {
        return $this->lines ??= $this->ownLines()
            ->with([
                'product.priceUnits',
                'priceUnit',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    public function isEmpty(): bool
    {
        return $this->lines()->isEmpty();
    }

    public function count(): float
    {
        return (float) $this->lines()->sum('qty');
    }

    public function channel(): SalesChannel
    {
        return SalesChannel::tryFrom((string) ($this->order()['channel'] ?? '')) ?? SalesChannel::Direct;
    }

    public function member(): ?Member
    {
        $id = $this->order()['member_id'] ?? null;

        return $id ? Member::find($id) : null;
    }

    public function table(): ?Table
    {
        $id = $this->order()['table_id'] ?? null;

        return $id ? Table::find($id) : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function totals(): array
    {
        if ($this->totals !== null) {
            return $this->totals;
        }

        if ($this->isEmpty()) {
            return $this->totals = [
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
                'channel' => $this->channel()->value,
                'fee' => 0.0,
                'fee_percent' => 0.0,
            ];
        }

        return $this->totals = app(SellingService::class)->calculate($this->checkoutInput());
    }

    /**
     * The SellingService::checkout() input for this cart and order, with the payment
     * fields merged on top. The friend price reason goes into the note, as POS v2 does.
     *
     * @param  array<string, mixed>  $payment
     * @return array<string, mixed>
     */
    public function checkoutInput(array $payment = []): array
    {
        $order = $this->order();
        $friend = (bool) $order['friend_price'];
        $note = trim((string) ($order['note'] ?? ''));

        if ($friend) {
            $reason = trim((string) ($order['friend_reason'] ?? ''));
            $note = $note !== '' ? $reason.' — '.$note : $reason;
        }

        $input = [
            'products' => $this->lines()->map(fn (CartItem $line): array => array_filter([
                'product_id' => $line->product_id,
                'qty' => (float) $line->qty,
                'discount_price' => (float) ($line->discount_price ?? 0),
                'price_unit_id' => $line->price_unit_id,
                'note' => $line->note !== null && $line->note !== '' ? $line->note : null,
            ], fn ($value) => $value !== null))->values()->all(),
            'member_id' => $order['member_id'] ?: null,
            'table_id' => $order['table_id'] ?: null,
            'discount_price' => empty($order['voucher']) ? $this->money($order['discount_price']) : 0,
            'voucher' => ($order['voucher'] ?? '') !== '' ? $order['voucher'] : null,
            'note' => $note !== '' ? $note : null,
            'friend_price' => $friend,
            'channel' => $this->channel()->value,
            'payment_method_id' => null,
        ];

        if ($friend) {
            $input['total_price'] = $this->money($order['custom_total']);
        }

        return array_merge($input, $payment);
    }

    /**
     * What is wrong with the order now (keys: lines.<id>, discount_price, voucher, custom_total).
     * Payment refuses to start while this is not empty.
     *
     * @return array<string, string>
     */
    public function issues(): array
    {
        $lines = $this->lines()->values();

        if ($lines->isEmpty()) {
            return [];
        }

        $totals = $this->totals();
        $order = $this->order();
        $issues = [];

        foreach ($totals['products'] as $i => $product) {
            $line = $lines->get($i);
            if ($line && (float) $product['discount_price'] > (float) $product['price']) {
                $issues['lines.'.$line->id] = __('The discount cannot be more than the line price.');
            }
        }

        $voucher = (string) ($order['voucher'] ?? '');
        if ($voucher !== '' && ! $totals['voucher_applied']) {
            $issues['voucher'] = app(VoucherService::class)->rejectionReason($voucher, (float) $totals['voucher_base_price'])
                ?? __('The voucher no longer applies.');
        }

        if (! $totals['friend_price']
            && (float) $totals['subtotal'] < (float) $totals['total_discount_per_item'] + (float) $totals['discount_price']) {
            $issues['discount_price'] = __('The discount cannot be more than the subtotal.');
        }

        if ($totals['friend_price']) {
            $customTotal = $this->money($order['custom_total']);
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
     * Add qty of a product (one line per product and price unit; adding again adds qty).
     * A non-empty note replaces the line note; a given discount replaces the line discount
     * (ignored while the Discount feature is off).
     */
    public function add(int $productId, float $qty = 1, ?string $note = null, float|int|string|null $discount = null, ?int $priceUnitId = null): CartItem
    {
        if ($qty <= 0) {
            throw new PosException(__('Quantity must be at least 1'));
        }

        $product = Product::query()->withAvailableStock()->with('priceUnits')->find($productId);
        if (! $product) {
            throw new PosException(__('Product not found'));
        }

        $priceUnit = $this->priceUnitOf($product, $priceUnitId);

        $line = $this->ownLines()
            ->where('product_id', $productId)
            ->where('price_unit_id', $priceUnit?->getKey())
            ->first();
        $newQty = (float) ($line?->qty ?? 0) + $qty;

        $this->ensureSellable($product, $newQty, $priceUnit);

        $line ??= new CartItem([
            'product_id' => $productId,
            'user_id' => auth()->id(),
        ]);
        $line->qty = $newQty;
        $line->price_unit_id = $priceUnit?->getKey();
        $line->price = (float) ($priceUnit?->selling_price ?? $product->selling_price) * $newQty;

        $note = $this->cleanNote($note);
        if ($note !== null) {
            $line->note = $note;
        }

        if (feature(Discount::class) && $discount !== null && $discount !== '') {
            $line->discount_price = $this->money($discount);
        }

        $line->save();
        $this->forget();

        return $line;
    }

    /**
     * A code from a keyboard-wedge scanner or the camera: add 1 of the product.
     */
    public function scan(string $code): Product
    {
        $code = trim($code);
        $product = $code !== '' ? Product::findByBarcodeOrSku($code) : null;

        if (! $product) {
            throw new PosException(__('No product with code :code', ['code' => $code]));
        }

        $this->add($product->id);

        return $product;
    }

    /**
     * The line editor's Save: qty (0 removes), price unit, discount and note in one go.
     * Validated before anything is written.
     */
    public function saveLine(int $cartItemId, float|int|string|null $qty, float|int|string|null $discount = null, ?string $note = null, ?int $priceUnitId = null): void
    {
        $line = $this->findLine($cartItemId);
        $qty = $this->money($qty);

        if ($qty <= 0) {
            $this->removeLine($cartItemId);

            return;
        }

        $product = $line->product;
        $priceUnit = $this->priceUnitOf($product, $priceUnitId);
        $this->ensureSellable($product, $qty, $priceUnit);

        $line->price_unit_id = $priceUnit?->getKey();
        $line->qty = $qty;
        $line->price = (float) $product->selling_price * $qty;
        $line->discount_price = feature(Discount::class) ? $this->money($discount) : ($line->discount_price ?? 0);
        $line->note = $this->cleanNote($note);
        $line->save();
        $this->forget();
    }

    public function setLineQty(int $cartItemId, float $qty): void
    {
        $line = $this->findLine($cartItemId);

        if ($qty <= 0) {
            $this->removeLine($cartItemId);

            return;
        }

        $this->ensureSellable($line->product, $qty, $line->priceUnit);

        $line->qty = $qty;
        $line->price = (float) $line->product->selling_price * $qty;
        $line->save();
        $this->forget();
    }

    public function increment(int $cartItemId): void
    {
        $this->setLineQty($cartItemId, (float) $this->findLine($cartItemId)->qty + 1);
    }

    public function decrement(int $cartItemId): void
    {
        $this->setLineQty($cartItemId, (float) $this->findLine($cartItemId)->qty - 1);
    }

    /**
     * Removing the last line starts a new sale, as POS v2 does.
     */
    public function removeLine(int $cartItemId): void
    {
        $this->ownLines()->whereKey($cartItemId)->delete();
        $this->forget();

        if ($this->ownLines()->doesntExist()) {
            $this->resetOrder();
        }
    }

    /**
     * Delete these lines of the signed-in cashier (moved into the browser's local cart).
     *
     * @param  list<int>  $ids
     */
    public function forgetLines(array $ids): void
    {
        if ($ids !== []) {
            $this->ownLines()->whereIn('id', $ids)->delete();
        }

        $this->forget();

        if ($this->ownLines()->doesntExist()) {
            $this->resetOrder();
        }
    }

    public function clear(): void
    {
        $this->ownLines()->delete();
        $this->resetOrder();
    }

    public function applyDiscount(float|int|string|null $amount): void
    {
        if (! feature(Discount::class)) {
            throw new PosException(__('Discounts are turned off for this store.'));
        }

        $this->putOrder([
            'discount_price' => $this->money($amount),
            'voucher' => null,
        ]);
    }

    /**
     * Check a code against the cart; applied → it replaces the manual discount.
     * Returns why it was refused, or null when applied.
     */
    public function applyVoucher(string $code): ?string
    {
        if (! Access::allows(null, VoucherFeature::class)) {
            return __('Vouchers are turned off for this store.');
        }

        $code = trim($code);
        if ($code === '') {
            return __('Enter a voucher code.');
        }

        if ($this->isEmpty()) {
            return __('Add an item to the cart first.');
        }

        $reason = app(VoucherService::class)->rejectionReason($code, (float) $this->totals()['voucher_base_price']);
        if ($reason !== null) {
            return $reason;
        }

        $this->putOrder([
            'voucher' => $code,
            'discount_price' => 0,
        ]);

        return null;
    }

    public function removeVoucher(): void
    {
        $this->putOrder(['voucher' => null]);
    }

    /**
     * Vouchers the cart can use today (active, quota left, minimum met).
     *
     * @return Collection<int, Voucher>
     */
    public function availableVouchers(): Collection
    {
        if (! Access::allows(null, VoucherFeature::class) || $this->isEmpty()) {
            return new Collection;
        }

        return Voucher::query()
            ->where('start_date', '<=', today()->format('Y-m-d'))
            ->where('expired', '>=', today()->format('Y-m-d'))
            ->where('kuota', '>', 0)
            ->where('minimal_buying', '<=', (float) $this->totals()['voucher_base_price'])
            ->orderBy('code')
            ->limit(20)
            ->get();
    }

    public static function membersEnabled(): bool
    {
        return Access::allows('read member', MemberFeature::class);
    }

    /**
     * @return Collection<int, Member>
     */
    public function searchMembers(string $search): Collection
    {
        if (! self::membersEnabled()) {
            return new Collection;
        }

        $search = trim($search);

        return Member::query()
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            }))
            ->orderBy('name')
            ->limit(20)
            ->get([
                'id',
                'name',
                'code',
                'email',
            ]);
    }

    public function selectMember(?int $memberId): void
    {
        if ($memberId !== null) {
            if (! self::membersEnabled()) {
                throw new PosException(__('Members are turned off for this store.'));
            }

            if (! Member::query()->whereKey($memberId)->exists()) {
                throw new PosException(__('Member not found'));
            }
        }

        $this->putOrder(['member_id' => $memberId]);
    }

    /**
     * @return Collection<int, Table>
     */
    public function tables(): Collection
    {
        return Table::query()->orderBy('number')->get([
            'id',
            'number',
        ]);
    }

    public function selectTable(?int $tableId): void
    {
        if ($tableId !== null && ! Table::query()->whereKey($tableId)->exists()) {
            throw new PosException(__('Table not found'));
        }

        $this->putOrder(['table_id' => $tableId]);
    }

    /**
     * Friend price: a custom total with a reason. Returns field errors (custom_total,
     * friend_reason); empty when applied.
     *
     * @return array<string, string>
     */
    public function applyCustomTotal(float|int|string|null $amount, ?string $reason): array
    {
        if (! Access::allows('use friend price')) {
            throw new PosException(__('You are not allowed to use a friend price.'));
        }

        $value = $this->money($amount);
        $reason = trim((string) $reason);
        $normal = (float) $this->totals()['normal_amount_due'];
        $errors = [];

        if ($value <= 0) {
            $errors['custom_total'] = __('The custom total must be more than 0.');
        } elseif ($value > $normal) {
            $errors['custom_total'] = __('A friend price cannot be more than the normal total.');
        }

        if ($reason === '') {
            $errors['friend_reason'] = __('Enter a reason for the custom total.');
        } elseif (mb_strlen($reason) > 255) {
            $errors['friend_reason'] = __('The reason may not be longer than 255 characters.');
        }

        if ($errors === []) {
            $this->putOrder([
                'friend_price' => true,
                'custom_total' => $value,
                'friend_reason' => $reason,
            ]);
        }

        return $errors;
    }

    public function clearCustomTotal(): void
    {
        $this->putOrder([
            'friend_price' => false,
            'custom_total' => null,
            'friend_reason' => null,
        ]);
    }

    public function saveNote(?string $note): void
    {
        $note = trim((string) $note);
        $this->putOrder(['note' => $note !== '' ? mb_substr($note, 0, 255) : null]);
    }

    public function setChannel(string $channel): SalesChannel
    {
        $case = SalesChannel::tryFrom($channel);

        if (! $case) {
            throw new PosException(__('Unknown sales channel'));
        }

        $this->putOrder(['channel' => $case->value]);

        return $case;
    }

    /**
     * The sale went through: empty the cart and forget the order.
     */
    public function complete(): void
    {
        $this->clear();
    }

    /**
     * An amount from an input → float ≥ 0. "12,500" with comma grouping is tolerated.
     */
    public function money(float|int|string|null $value): float
    {
        if (is_string($value)) {
            $value = preg_replace('/[^0-9.]/', '', str_replace(',', '', $value));
        }

        return max(0, (float) ($value ?: 0));
    }

    public function forget(): void
    {
        $this->lines = null;
        $this->totals = null;
    }

    /**
     * The signed-in cashier's lines (CartItem::cashier() without the Filament panel).
     */
    private function ownLines(): Builder
    {
        return CartItem::query()->where('user_id', auth()->id());
    }

    private function findLine(int $cartItemId): CartItem
    {
        $line = $this->ownLines()->with([
            'product',
            'priceUnit',
        ])->find($cartItemId);

        if (! $line || ! $line->product) {
            throw new PosException(__('This item is no longer in the cart.'));
        }

        return $line;
    }

    private function priceUnitOf(Product $product, ?int $priceUnitId): ?PriceUnit
    {
        if ($priceUnitId === null) {
            return null;
        }

        $priceUnit = $product->priceUnits()->whereKey($priceUnitId)->first();
        if (! $priceUnit) {
            throw new PosException(__('Price unit not found'));
        }

        return $priceUnit;
    }

    /**
     * Checkout needs every line to be at least 1, and stock counted like CheckProductStock:
     * a price unit multiplies the quantity into base units.
     */
    private function ensureSellable(Product $product, float $qty, ?PriceUnit $priceUnit = null): void
    {
        if ($qty < 1) {
            throw new PosException(__('Quantity must be at least 1'));
        }

        if (! $product->tracksStock()) {
            return;
        }

        $available = isset($product->available_stock)
            ? (float) $product->available_stock
            : (float) Product::query()->withAvailableStock()->find($product->id)?->available_stock;

        if ($available < $qty * (float) ($priceUnit?->stock ?? 1)) {
            throw new PosException(__('Stock is out'));
        }
    }

    private function cleanNote(?string $note): ?string
    {
        $note = trim((string) $note);

        return $note !== '' ? mb_substr($note, 0, 255) : null;
    }
}
