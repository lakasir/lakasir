<?php

namespace App\Services\MobileApp\Pos;

use App\Features\Member as MemberFeature;
use App\Livewire\App\Support\Access;
use App\Models\Company;
use App\Models\Tenants\CartItem;
use Illuminate\Database\Eloquent\Builder;

/**
 * Small rules shared by the cashier screens and the offline snapshot. The cart itself lives in the
 * browser (POS-STATE.md); the cart_items of /member are never read or changed here.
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
