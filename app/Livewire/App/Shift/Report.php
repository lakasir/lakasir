<?php

namespace App\Livewire\App\Shift;

use App\Features\PosV2;
use App\Livewire\App\Pos\Concerns\PrintsReceipts;
use App\Livewire\App\Pos\PosScreen;
use App\Models\Tenants\CashDrawer;
use App\Services\MobileApp\Pos\PosReceipts;
use Livewire\Attributes\Computed;

/**
 * Shift report (POS v2 shift/report): CashDrawerService::summary() of a drawer, the open
 * one by default, with print. A supervisor view: close cash drawer.
 */
class Report extends PosScreen
{
    use PrintsReceipts;

    protected string|array|null $permission = 'close cash drawer';

    protected ?string $feature = PosV2::class;

    public ?int $recordId = null;

    public function mount(?int $record = null): void
    {
        $this->recordId = $record
            ?? CashDrawer::lastOpened()->value('id')
            ?? CashDrawer::query()->latest('id')->value('id');
    }

    #[Computed]
    public function report(): ?array
    {
        return $this->recordId ? app(PosReceipts::class)->shiftReport($this->recordId) : null;
    }

    public function render()
    {
        return view('livewire.app.shift.report')->title(__('Shift report'));
    }
}
