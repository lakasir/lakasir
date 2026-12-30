<?php

namespace App\Livewire\App\Pos;

use App\Enums\SalesChannel;
use App\Features\Discount;
use App\Features\PosV2;
use App\Features\ProductBarcode;
use App\Features\ProductStock;
use App\Features\SellingTax;
use App\Features\Voucher as VoucherFeature;
use App\Livewire\App\Pos\Concerns\ServesLocalCart;
use App\Livewire\App\Screen;
use App\Livewire\App\Support\Access;
use App\Livewire\App\Support\LocalDay;
use App\Services\MobileApp\Pos\PosCart;
use App\Services\MobileApp\Pos\PosShift;
use Livewire\Attributes\Computed;

/**
 * Base of the cashier screens: the POS v2 gate (create selling + PosV2 flag), the shift gate and
 * the server-only actions of the local-first cashier. Cart, totals and payment run in the browser
 * (Alpine.data('appPos'), POS-STATE.md), the same online and offline.
 *
 * @property-read PosShift $shift
 */
abstract class PosScreen extends Screen
{
    use ServesLocalCart;

    protected string|array|null $permission = 'create selling';

    protected ?string $feature = PosV2::class;

    #[Computed]
    public function shift(): PosShift
    {
        return app(PosShift::class);
    }

    /**
     * Selling waits for an open shift when the store uses cash drawers.
     */
    protected function redirectWhenShiftClosed(): bool
    {
        if (! $this->shift->needsShift()) {
            return false;
        }

        $this->redirect(route('app.shift.open'), navigate: true);

        return true;
    }

    /**
     * An amount typed on the keypad → float ≥ 0 (PosCart::money()).
     */
    protected function money(float|int|string|null $value): float
    {
        return app(PosCart::class)->money($value);
    }

    public function showStock(): bool
    {
        return (bool) feature(ProductStock::class);
    }

    public function canScan(): bool
    {
        return (bool) feature(ProductBarcode::class);
    }

    public function discountEnabled(): bool
    {
        return (bool) feature(Discount::class);
    }

    public function voucherEnabled(): bool
    {
        return Access::allows(null, VoucherFeature::class);
    }

    public function taxEnabled(): bool
    {
        return (bool) feature(SellingTax::class);
    }

    public function membersEnabled(): bool
    {
        return PosCart::membersEnabled();
    }

    /**
     * @return array<int, SalesChannel>
     */
    public function channels(): array
    {
        return SalesChannel::cases();
    }

    /**
     * Options of the cashier's Alpine component (pos.js).
     *
     * @return array<string, mixed>
     */
    public function posOptions(?array $sale = null): array
    {
        return [
            'urls' => [
                'pos' => route('app.pos'),
                'cart' => route('app.pos.cart'),
                'payment' => route('app.pos.payment'),
                'success' => route('app.pos.success', ['record' => '__REF__']),
                'shift' => route('app.shift.open'),
                'receipt' => route('app.pos.history.show', ['record' => '__ID__']),
            ],
            'successShell' => Success::SHELL,
            'dueDate' => now(LocalDay::timezone())->addDays(14)->toDateString(),
            'sale' => $sale,
        ];
    }
}
