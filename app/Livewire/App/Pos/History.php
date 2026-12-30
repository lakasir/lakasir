<?php

namespace App\Livewire\App\Pos;

use App\Features\PosV2;
use App\Livewire\App\ListScreen;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\Selling;
use App\Services\MobileApp\Pos\PosShift;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Throwable;

/**
 * POS sales history (POS v2 BrowsesHistory): paid sales of this shift, today or a chosen
 * day, newest first, searchable by code. Tap → app.pos.history.show (receipt + reprint).
 *
 * @extends ListScreen<Selling>
 *
 * @property-read ?CashDrawer $drawer
 */
class History extends ListScreen
{
    protected string|array|null $permission = 'create selling';

    protected ?string $feature = PosV2::class;

    public function mount(): void
    {
        $this->filters = array_merge([
            'range' => $this->drawer ? 'shift' : 'today',
            'date' => null,
        ], $this->filters);
        $this->updatedFilters();
    }

    #[Computed]
    public function drawer(): ?CashDrawer
    {
        return app(PosShift::class)->openDrawer();
    }

    public function updatedFilters(): void
    {
        if (($this->filters['range'] ?? null) === 'shift' && ! $this->drawer) {
            $this->filters['range'] = 'today';
        }
    }

    public function hasActiveFilters(): bool
    {
        return trim($this->search) !== '' || ($this->filters['range'] ?? 'today') === 'date';
    }

    public function resetList(): void
    {
        parent::resetList();
        $this->filters = [
            'range' => $this->drawer ? 'shift' : 'today',
            'date' => null,
        ];
    }

    protected function query(): Builder
    {
        return Selling::query()
            ->isPaid()
            ->with([
                'paymentMethod:id,name',
                'member:id,name',
            ])
            ->orderByDesc('date')
            ->orderByDesc('id');
    }

    protected function searchColumns(): array
    {
        return ['code'];
    }

    protected function applyFilters(Builder $query, array $filters): Builder
    {
        $range = $filters['range'] ?? 'today';

        if ($range === 'shift' && $this->drawer) {
            return $query->where('cash_drawer_id', $this->drawer->id);
        }

        $timezone = app(PosShift::class)->timezone();
        $day = Carbon::now($timezone)->startOfDay();

        if ($range === 'date' && ! empty($filters['date'])) {
            try {
                $day = Carbon::createFromFormat('Y-m-d', (string) $filters['date'], $timezone)->startOfDay();
            } catch (Throwable) {
                $day = Carbon::now($timezone)->startOfDay();
            }
        }

        return $query->where('date', '>=', $day->copy()->utc()->format('Y-m-d H:i:s'))
            ->where('date', '<', $day->copy()->addDay()->utc()->format('Y-m-d H:i:s'));
    }

    public function render()
    {
        return view('livewire.app.pos.history')->title(__('Sales history'));
    }
}
