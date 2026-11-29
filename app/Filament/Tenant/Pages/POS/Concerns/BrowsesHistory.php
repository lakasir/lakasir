<?php

namespace App\Filament\Tenant\Pages\POS\Concerns;

use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\Profile;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Throwable;

/**
 * Sales history and receipt: paid sales of this shift / today / a chosen day,
 * receipt view with reprint. Views: pos/history/*, pos/receipt/*.
 *
 * The list is only queried while the history screen is open ($historyOpen),
 * so the cashier screen does not pay for it on every request.
 *
 * Owner: history area.
 */
trait BrowsesHistory
{
    /** Sales loaded per page of the infinite scroll. */
    public static int $historyPageSize = 20;

    /** True while the history screen is shown (set by openHistory, cleared by closeHistory). */
    public bool $historyOpen = false;

    /** 'shift' (the open cash drawer) | 'today' | 'date' ($historyDate). */
    public string $historyRange = 'today';

    /** Chosen day for the 'date' range, Y-m-d in the user's timezone. */
    public ?string $historyDate = null;

    /** Only the signed-in cashier's sales. */
    public bool $historyOnlyMine = true;

    /** Pages loaded so far (infinite scroll). */
    public int $historyPage = 1;

    /** The sale whose receipt is shown. */
    public ?int $historySelectedId = null;

    public function mountHistory(): void
    {
        $this->historyRange = $this->historyDefaultRange();
    }

    /** Menu → Sales history: load the default window (this shift, else today). */
    public function openHistory(): void
    {
        $this->authorizeHistory();

        $this->historyOpen = true;
        $this->historyRange = $this->historyDefaultRange();
        $this->historyDate = null;
        $this->historyOnlyMine = true;
        $this->historyPage = 1;
        $this->historySelectedId = null;
        $this->forgetHistory();
    }

    /** Back to the catalog: stop querying the list. */
    public function closeHistory(): void
    {
        $this->historyOpen = false;
        $this->historySelectedId = null;
    }

    /** Filter chip: 'shift' | 'today' | 'date' (with a Y-m-d day). */
    public function setHistoryRange(string $range, ?string $date = null): void
    {
        $this->authorizeHistory();

        if ($range === 'shift' && ! $this->historyDrawer()) {
            $range = 'today';
        }
        if ($range === 'date') {
            try {
                $this->historyDate = Carbon::createFromFormat('Y-m-d', (string) $date)->format('Y-m-d');
            } catch (Throwable) {
                $this->toast(__('Pick a date'), 'danger');

                return;
            }
        }
        if (! in_array($range, ['shift', 'today', 'date'], true)) {
            $range = 'today';
        }

        $this->historyRange = $range;
        $this->resetHistoryList();
    }

    public function toggleHistoryOnlyMine(): void
    {
        $this->authorizeHistory();

        $this->historyOnlyMine = ! $this->historyOnlyMine;
        $this->resetHistoryList();
    }

    /** Infinite scroll sentinel reached: one more page. */
    public function loadMoreHistory(): void
    {
        $this->authorizeHistory();

        if ($this->historyOpen && ($this->historyList['hasMore'] ?? false)) {
            $this->historyPage++;
            $this->forgetHistory();
        }
    }

    /** Show a sale's receipt (phone: detail view; tablet: right pane). Null goes back to the list. */
    public function selectHistorySale(?int $sellingId): void
    {
        $this->authorizeHistory();

        $this->historySelectedId = $sellingId;
        unset($this->historySelected);
    }

    /**
     * The loaded sales: ['items' => Collection<Selling>, 'hasMore' => bool, 'error' => bool].
     *
     * @return array{items: Collection<int, Model>, hasMore: bool, error: bool}
     */
    #[Computed]
    public function historyList(): array
    {
        if (! $this->historyOpen || ! can('read selling')) {
            return ['items' => collect(), 'hasMore' => false, 'error' => false];
        }

        try {
            $limit = $this->historyPage * static::$historyPageSize;
            $rows = $this->historyQuery()
                ->with(['paymentMethod:id,name', 'member:id,name'])
                ->orderByDesc('date')
                ->orderByDesc('id')
                ->limit($limit + 1)
                ->get();

            return [
                'items' => $rows->take($limit)->values(),
                'hasMore' => $rows->count() > $limit,
                'error' => false,
            ];
        } catch (Throwable $e) {
            report($e);

            return ['items' => collect(), 'hasMore' => false, 'error' => true];
        }
    }

    /** The selected sale with what its receipt needs, or null. */
    #[Computed]
    public function historySelected(): ?Selling
    {
        if (! $this->historySelectedId || ! can('read selling')) {
            return null;
        }

        return static::receiptSelling($this->historySelectedId);
    }

    /** The open cash drawer when the store uses drawers, else null. */
    #[Computed]
    public function historyDrawer(): ?CashDrawer
    {
        if (! Setting::get('cash_drawer_enabled', false)) {
            return null;
        }

        return CashDrawer::lastOpened()->first();
    }

    /** The user's timezone (receipt and day windows). */
    public static function historyTimezone(): string
    {
        return Profile::get()->timezone ?: (string) config('app.timezone', 'UTC');
    }

    /**
     * A sale this user may print: any sale with `read selling`, otherwise only their own
     * (a cashier prints the sale they just made, never another cashier's by ID).
     */
    public static function printableSelling(int $sellingId): ?Selling
    {
        $selling = static::receiptSelling($sellingId);

        if (! $selling) {
            return null;
        }

        return can('read selling') || (int) $selling->user_id === (int) Filament::auth()->id() ? $selling : null;
    }

    /** A sale (company-scoped by the model) with the relations its receipt prints. */
    public static function receiptSelling(int $sellingId): ?Selling
    {
        return Selling::query()
            ->with(['sellingDetails.product:id,name', 'user:id,name,email', 'paymentMethod', 'member:id,name', 'table'])
            ->find($sellingId);
    }

    protected function historyQuery(): Builder
    {
        $query = Selling::query()->isPaid();

        $drawer = $this->historyRange === 'shift' ? $this->historyDrawer : null;
        if ($drawer) {
            $query->where('cash_drawer_id', $drawer->id);
        } else {
            $tz = static::historyTimezone();
            $day = $this->historyRange === 'date' && $this->historyDate
                ? Carbon::createFromFormat('Y-m-d', $this->historyDate, $tz)->startOfDay()
                : Carbon::now($tz)->startOfDay();
            $query->where('date', '>=', $day->copy()->utc()->format('Y-m-d H:i:s'))
                ->where('date', '<', $day->copy()->addDay()->utc()->format('Y-m-d H:i:s'));
        }

        if ($this->historyOnlyMine) {
            $query->where('user_id', auth()->id());
        }

        return $query;
    }

    protected function historyDefaultRange(): string
    {
        return $this->historyDrawer ? 'shift' : 'today';
    }

    protected function resetHistoryList(): void
    {
        $this->historyPage = 1;
        $this->historySelectedId = null;
        $this->forgetHistory();
    }

    protected function forgetHistory(): void
    {
        unset($this->historyList, $this->historySelected, $this->historyDrawer);
    }

    protected function authorizeHistory(): void
    {
        abort_unless(can('read selling'), 403);
    }
}
