<?php

namespace App\Services\MobileApp\Pos;

use App\Features\Member as MemberFeature;
use App\Livewire\App\Support\Access;
use App\Models\Company;
use App\Models\Tenants\CartItem;
use Illuminate\Database\Eloquent\Builder;

/**
 * The server cart from before the cashier became local-first: cart_items rows of the
 * signed-in cashier and an order in the session, one per company and cashier. The browser
 * moves it into its local cart once (POS-STATE.md); nothing writes it any more.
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

    public function resetOrder(): void
    {
        session()->forget(self::sessionKey());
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

        if ($this->ownLines()->doesntExist()) {
            $this->resetOrder();
        }
    }

    public static function membersEnabled(): bool
    {
        return Access::allows('read member', MemberFeature::class);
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

    /**
     * The signed-in cashier's lines (CartItem::cashier() without the Filament panel).
     */
    private function ownLines(): Builder
    {
        return CartItem::query()->where('user_id', auth()->id());
    }
}
