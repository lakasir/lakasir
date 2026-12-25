<?php

namespace App\Livewire\App\Shift;

use App\Livewire\App\Pos\Concerns\PrintsReceipts;
use App\Livewire\App\Pos\PosScreen;
use Livewire\Attributes\Locked;

/**
 * Close shift (POS v2 shift/close): blind count (expected cash hidden) → confirm →
 * summary with the difference and the shift report print.
 */
class Close extends PosScreen
{
    use PrintsReceipts;

    protected string|array|null $permission = [
        'create selling',
        'close cash drawer',
    ];

    #[Locked]
    public ?int $drawerId = null;

    #[Locked]
    public ?array $summary = null;

    #[Locked]
    public bool $closedElsewhere = false;

    public function mount(): void
    {
        if (! $this->shift->enabled()) {
            $this->redirect(route('app.pos'), navigate: true);

            return;
        }

        $this->drawerId = $this->shift->openDrawer()?->id;
    }

    public function closeShift(float|int|string|null $counted = null): void
    {
        $result = $this->shift->close($this->money($counted), $this->drawerId);

        if ($result === null) {
            $this->drawerId = null;
            $this->toast(__('No shift is open.'), 'info');

            return;
        }

        $this->closedElsewhere = $result['closed_elsewhere'];
        $this->summary = $this->shift->summary($result['drawer']);

        if (! $this->closedElsewhere) {
            $this->toast(__('Shift closed'));
        }
    }

    public function render()
    {
        return view('livewire.app.shift.close')->title($this->summary ? __('Shift summary') : __('Close shift'));
    }
}
