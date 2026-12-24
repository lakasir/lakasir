<?php

namespace App\Livewire\App\Shift;

use App\Enums\CashMovementType;
use App\Livewire\App\Pos\PosScreen;
use App\Services\MobileApp\Pos\PosException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;

/**
 * Cash in / out (POS v2 shift/movement, Cashier v1 cash movement): money put in or taken
 * out of the open drawer outside a sale, through CashDrawerService::recordMovement().
 */
class Movement extends PosScreen
{
    protected string|array|null $permission = ['create selling', 'movement cash drawer'];

    public string $type = 'out';

    public float|int|string|null $amount = null;

    public string $reason = '';

    public function mount(): void
    {
        if (! $this->shift->openDrawer()) {
            $this->flashToast(__('No shift is open.'), 'info');
            $this->redirect(route('app.pos'), navigate: true);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    #[Computed]
    public function movements(): array
    {
        $drawer = $this->shift->openDrawer();

        return $drawer ? array_reverse($this->shift->summary($drawer)['movements']) : [];
    }

    public function save(): void
    {
        $this->validate([
            'type' => ['required', Rule::in(array_column(CashMovementType::cases(), 'value'))],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'max:255'],
        ], [], ['type' => __('Type'), 'amount' => __('Amount'), 'reason' => __('Reason')]);

        try {
            $this->shift->recordMovement($this->type, $this->cart->money($this->amount), trim($this->reason));
        } catch (PosException $e) {
            $this->flashToast($e->getMessage(), 'info');
            $this->redirect(route('app.pos'), navigate: true);

            return;
        } catch (ValidationException $e) {
            $this->toastError((string) collect($e->errors())->flatten()->first());

            return;
        }

        $this->amount = null;
        $this->reason = '';
        unset($this->movements);
        $this->toast(__('Cash movement recorded'));
    }

    public function render()
    {
        return view('livewire.app.shift.movement')->title(__('Cash in / out'));
    }
}
