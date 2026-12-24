<?php

namespace App\Livewire\App\Pos;

use App\Features\Discount;
use App\Features\SellingTax;
use App\Features\Voucher as VoucherFeature;
use App\Livewire\App\Pos\Concerns\PicksMember;
use App\Livewire\App\Shift\Concerns\RemindsShift;
use App\Models\Tenants\CartItem;
use App\Services\MobileApp\Pos\PosCart;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * The cart (POS v2 EditsOrder): lines with qty / price unit / discount / note, the order
 * rows (member, table, discount, voucher, custom total, note, sales channel), the server
 * totals and the issues that block payment. Pay opens app.pos.payment, or, with `pane`
 * (the app.pos right pane from 840px), swaps the pane to payment.
 */
class Cart extends PosScreen
{
    use PicksMember;
    use RemindsShift;

    /**
     * @var array{id: ?int, qty: int|float|string, discount: float|int|string|null, note: ?string, price_unit_id: int|string|null}
     */
    public array $line = ['id' => null, 'qty' => 1, 'discount' => null, 'note' => null, 'price_unit_id' => ''];

    public float|int|string|null $discountAmount = null;

    public string $voucherCode = '';

    public ?string $voucherError = null;

    public float|int|string|null $customTotal = null;

    public ?string $friendReason = null;

    public ?string $orderNote = null;

    #[Locked]
    public bool $pane = false;

    public function mount(bool $pane = false): void
    {
        $this->pane = $pane;
        $this->redirectWhenShiftClosed();
    }

    #[Computed]
    public function editingLine(): ?CartItem
    {
        return $this->line['id'] ? $this->cart->lines()->firstWhere('id', $this->line['id']) : null;
    }

    public function discountEnabled(): bool
    {
        return (bool) feature(Discount::class);
    }

    public function voucherEnabled(): bool
    {
        return (bool) feature(VoucherFeature::class);
    }

    public function taxEnabled(): bool
    {
        return (bool) feature(SellingTax::class);
    }

    public function editLine(int $cartItemId): void
    {
        $line = $this->cart->lines()->firstWhere('id', $cartItemId);

        if (! $line) {
            $this->toastError(__('This item is no longer in the cart.'));

            return;
        }

        $this->resetErrorBag();
        $this->line = [
            'id' => $line->id,
            'qty' => (float) $line->qty,
            'discount' => (float) ($line->discount_price ?? 0) ?: null,
            'note' => $line->note,
            'price_unit_id' => $line->price_unit_id ?? '',
        ];
        unset($this->editingLine);
        $this->openSheet('line');
    }

    public function saveLine(): void
    {
        $unit = $this->line['price_unit_id'];

        $saved = $this->attempt(fn (PosCart $cart) => $cart->saveLine(
            (int) $this->line['id'],
            $this->line['qty'],
            $this->line['discount'],
            $this->line['note'],
            $unit === '' || $unit === null ? null : (int) $unit,
        ));

        if ($saved) {
            $this->closeSheet();
            $this->afterLinesChanged();
        }
    }

    public function removeLine(int $cartItemId): void
    {
        $this->attempt(fn (PosCart $cart) => $cart->removeLine($cartItemId));
        $this->closeSheet();
        $this->afterLinesChanged();
    }

    public function increment(int $cartItemId): void
    {
        $this->attempt(fn (PosCart $cart) => $cart->increment($cartItemId));
        $this->afterLinesChanged();
    }

    public function decrement(int $cartItemId): void
    {
        $this->attempt(fn (PosCart $cart) => $cart->decrement($cartItemId));
        $this->afterLinesChanged();
    }

    public function clear(): void
    {
        $this->cart->clear();

        if ($this->pane) {
            $this->closeSheet();
            $this->toast(__('The cart is empty'));
            $this->notifyCatalog();

            return;
        }

        $this->flashToast(__('The cart is empty'));
        $this->redirect(route('app.pos'), navigate: true);
    }

    public function openDiscount(): void
    {
        $order = $this->cart->order();
        $this->discountAmount = empty($order['voucher']) && (float) $order['discount_price'] > 0 ? (float) $order['discount_price'] : null;
        $this->openSheet('discount');
    }

    public function applyDiscount(): void
    {
        if ($this->attempt(fn (PosCart $cart) => $cart->applyDiscount($this->discountAmount))) {
            $this->voucherError = null;
            $this->closeSheet();
        }
    }

    public function openVoucher(): void
    {
        $this->voucherCode = (string) ($this->cart->order()['voucher'] ?? '');
        $this->voucherError = null;
        $this->openSheet('voucher');
    }

    public function applyVoucher(?string $code = null): void
    {
        $this->voucherError = $this->cart->applyVoucher($code ?? $this->voucherCode);

        if ($this->voucherError === null) {
            $this->closeSheet();
        }
    }

    public function removeVoucher(): void
    {
        $this->cart->removeVoucher();
        $this->voucherCode = '';
        $this->voucherError = null;
    }

    public function selectTable(?int $tableId): void
    {
        if ($this->attempt(fn (PosCart $cart) => $cart->selectTable($tableId))) {
            $this->closeSheet();
        }
    }

    public function openCustomTotal(): void
    {
        $order = $this->cart->order();
        $this->resetErrorBag(['customTotal', 'friendReason']);
        $this->customTotal = $order['friend_price'] ? $order['custom_total'] : null;
        $this->friendReason = $order['friend_reason'];
        $this->openSheet('custom-total');
    }

    public function applyCustomTotal(): void
    {
        $this->resetErrorBag(['customTotal', 'friendReason']);
        $errors = [];

        $applied = $this->attempt(function (PosCart $cart) use (&$errors): void {
            $errors = $cart->applyCustomTotal($this->customTotal, $this->friendReason);
        });

        if (! $applied) {
            return;
        }

        if (isset($errors['custom_total'])) {
            $this->addError('customTotal', $errors['custom_total']);
        }
        if (isset($errors['friend_reason'])) {
            $this->addError('friendReason', $errors['friend_reason']);
        }

        if ($errors === []) {
            $this->closeSheet();
        }
    }

    public function clearCustomTotal(): void
    {
        $this->cart->clearCustomTotal();
        $this->customTotal = null;
        $this->friendReason = null;
        $this->resetErrorBag(['customTotal', 'friendReason']);
        $this->closeSheet();
    }

    public function openNote(): void
    {
        $this->orderNote = $this->cart->order()['note'];
        $this->openSheet('note');
    }

    public function saveNote(): void
    {
        $this->cart->saveNote($this->orderNote);
        $this->closeSheet();
    }

    /**
     * The Pay button: refuses an empty cart or an order with issues, else opens payment.
     */
    public function checkout(): void
    {
        $this->cart->forget();

        if ($this->cart->isEmpty()) {
            $this->toastError(__('The cart is empty'));

            return;
        }

        $issues = $this->cart->issues();
        if ($issues !== []) {
            $this->toastError((string) reset($issues));

            return;
        }

        if ($this->pane) {
            $this->dispatch('app-pos-pane', step: 'payment')->to(Pane::class);

            return;
        }

        $this->redirect(route('app.pos.payment'), navigate: true);
    }

    public function qty(float|int|string|null $value): string
    {
        $value = (float) $value;

        return $value == round($value) ? (string) (int) round($value) : rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    public function render()
    {
        return view('livewire.app.pos.cart')->title(__('Cart'));
    }

    private function afterLinesChanged(): void
    {
        if ($this->pane) {
            $this->cart->forget();
            $this->notifyCatalog();

            return;
        }

        if ($this->cart->isEmpty()) {
            $this->redirect(route('app.pos'), navigate: true);
        }
    }

    private function notifyCatalog(): void
    {
        $this->dispatch('app-pos-pane-changed')->to(Catalog::class);
    }
}
