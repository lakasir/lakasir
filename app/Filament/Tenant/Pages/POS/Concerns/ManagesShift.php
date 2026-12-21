<?php

namespace App\Filament\Tenant\Pages\POS\Concerns;

use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\Profile;
use App\Models\Tenants\Setting;
use App\Services\Tenants\CashDrawerService;
use Carbon\CarbonInterface;
use Exception;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Renderless;

/**
 * Shift (cash drawer): open-shift gate, close shift with summary, shift report.
 * Views: pos/shift/*.
 *
 * The drawer is store-wide: one open drawer is shared by every cashier, so the
 * state below is re-read (refreshShift) whenever another cashier may have changed it.
 *
 * Owner: shift area.
 */
trait ManagesShift
{
    /** The store uses cash drawers (setting cash_drawer_enabled). */
    public bool $shiftEnabled = false;

    /** The open drawer, null when none is open. */
    public ?int $shiftDrawerId = null;

    /** When the open drawer was opened, in the user's timezone (ISO 8601). */
    public ?string $shiftOpenedAt = null;

    /** Close-shift result: CashDrawerService::summary() with the times formatted, null before closing. */
    public ?array $shiftSummary = null;

    /** The drawer had already been closed by someone else when this cashier tried to close it. */
    public bool $shiftClosedElsewhere = false;

    /** Bumped by startCloseShift() so the close screen's Alpine state starts over. */
    public int $shiftCloseRun = 0;

    public function mountShift(): void
    {
        $this->refreshShift();
    }

    /**
     * True when the store uses cash drawers and none is open: the page shows the
     * open-shift gate instead of the catalog.
     */
    public function needsShift(): bool
    {
        return $this->shiftEnabled && $this->shiftDrawerId === null;
    }

    /** The menu offers "Close shift": a drawer is open and the user may close it. */
    public function canCloseShift(): bool
    {
        return $this->shiftEnabled && $this->shiftDrawerId !== null && can('close cash drawer');
    }

    /** The menu offers "Cash in / out": a drawer is open and the user may record movements. */
    public function canMoveCash(): bool
    {
        return $this->shiftEnabled && $this->shiftDrawerId !== null && can('movement cash drawer');
    }

    /** "Shift opened 08:15" (date added when it was not opened today), null when no shift is open. */
    public function shiftOpenedLabel(): ?string
    {
        if ($this->shiftOpenedAt === null) {
            return null;
        }

        $openedAt = Carbon::parse($this->shiftOpenedAt);
        $time = $openedAt->isToday() ? $openedAt->format('H:i') : $openedAt->translatedFormat('j M, H:i');

        return __('Shift opened :time', ['time' => $time]);
    }

    /** Menu → Close shift: reset the close-shift screen to its first step. */
    public function startCloseShift(): void
    {
        $this->refreshShift();
        $this->shiftSummary = null;
        $this->shiftClosedElsewhere = false;
        $this->shiftCloseRun++;
    }

    /** Polling is skipped entirely when the reminder is off (shift_reminder_hours = 0). */
    public function shiftReminderEnabled(): bool
    {
        return $this->shiftEnabled && CashDrawer::reminderHours() > 0;
    }

    /**
     * Reminder → the cashier needs more time: quiet for the minutes they asked
     * for, counted from now. Not from the shift's own threshold: a shift that
     * already ran past it would otherwise be snoozed into the past and pop
     * straight back up.
     */
    #[Renderless]
    public function snoozeShiftReminder(int $minutes = 30): void
    {
        $minutes = max(5, min(240, $minutes));

        CashDrawer::lastOpened()->first()?->update([
            'reminder_snoozed_until' => now()->addMinutes($minutes),
        ]);
    }

    /** Re-read the drawer state (after a checkout refused for a closed drawer, etc.). */
    public function refreshShift(): void
    {
        $this->shiftEnabled = (bool) Setting::get('cash_drawer_enabled', false);

        $drawer = $this->shiftEnabled ? CashDrawer::lastOpened()->first() : null;
        $this->shiftDrawerId = $drawer?->id;
        $this->shiftOpenedAt = $drawer?->created_at?->setTimezone($this->shiftTimezone())->toIso8601String();
    }

    /** Gate → Open shift with the counted starting cash (0 allowed). */
    public function openShift(float|string $cash): void
    {
        abort_unless(can('open cash drawer'), 403);

        $cash = $this->money($cash);

        try {
            DB::beginTransaction();
            $alreadyOpen = CashDrawer::lastOpened()->lockForUpdate()->exists();
            if (! $alreadyOpen) {
                CashDrawer::create([
                    'cash' => $cash,
                    'opened_by' => auth()->id(),
                ]);
            }
            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            report($e);
            $this->toast(__('Something went wrong. Please try again.'), 'danger');

            return;
        }

        $this->refreshShift();
        $this->toast($alreadyOpen ? __('Someone already opened the shift') : __('Shift opened'), $alreadyOpen ? 'info' : 'success');
    }

    /** Cash in / out sheet → Save: record cash put in or taken out of the open drawer. */
    public function recordCashMovement(string $type, float|string $amount, string $reason): bool
    {
        abort_unless(can('movement cash drawer'), 403);

        $drawer = $this->shiftDrawerId ? CashDrawer::find($this->shiftDrawerId) : null;
        if ($drawer === null) {
            $this->refreshShift();
            $this->toast(__('No shift is open.'), 'info');

            return false;
        }

        try {
            app(CashDrawerService::class)->recordMovement($drawer, [
                'type' => $type,
                'amount' => $this->money($amount),
                'reason' => $reason,
            ]);
        } catch (ValidationException $e) {
            $this->refreshShift();
            $this->toast((string) collect($e->errors())->flatten()->first(), 'danger');

            return false;
        }

        $this->toast(__('Cash movement recorded'));

        return true;
    }

    /**
     * Close-shift screen → confirm: close the open drawer with the counted cash and
     * keep its summary for the summary step.
     */
    public function closeShift(float|string $counted): void
    {
        abort_unless(can('close cash drawer'), 403);

        $counted = $this->money($counted);

        try {
            DB::beginTransaction();
            $drawer = $this->shiftDrawerId
                ? CashDrawer::lockForUpdate()->find($this->shiftDrawerId)
                : CashDrawer::lastOpened()->lockForUpdate()->first();

            if ($drawer === null) {
                DB::commit();
                $this->refreshShift();
                $this->toast(__('No shift is open.'), 'info');

                return;
            }

            $closedElsewhere = $drawer->closed_by !== null;
            if (! $closedElsewhere) {
                $drawer->update([
                    'closed_by' => auth()->id(),
                    'closed_at' => now(),
                    'counted_cash' => $counted,
                ]);
            }
            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            report($e);
            $this->toast(__('Something went wrong. Please try again.'), 'danger');

            return;
        }

        $this->shiftClosedElsewhere = $closedElsewhere;
        $this->shiftSummary = $this->shiftSummaryFor($drawer->fresh());
        $this->refreshShift();

        if (! $closedElsewhere) {
            $this->toast(__('Shift closed'));
        }
    }

    /** Summary → Done: back to the page, which shows the open-shift gate. */
    public function finishCloseShift(): void
    {
        $this->shiftSummary = null;
        $this->shiftClosedElsewhere = false;
        $this->refreshShift();
    }

    /** Who may see a shift report: the cash drawer summary is a supervisor view. */
    protected function canReadShiftReport(): bool
    {
        return can('close cash drawer');
    }

    /** Summary of any drawer for the shift report partial, null when it does not exist or is not readable. */
    public function shiftReport(int $cashDrawerId): ?array
    {
        if (! $this->canReadShiftReport()) {
            return null;
        }

        $drawer = CashDrawer::find($cashDrawerId);

        return $drawer ? $this->shiftSummaryFor($drawer) : null;
    }

    /** 'short' | 'over' | 'balanced' | null (not counted). */
    public function shiftVerdict(?float $difference): ?string
    {
        return match (true) {
            $difference === null => null,
            $difference < -0.004 => 'short',
            $difference > 0.004 => 'over',
            default => 'balanced',
        };
    }

    /** Signed difference: "+Rp 2.000", "-Rp 2.000", "Rp 0". */
    public function shiftSignedMoney(float $value): string
    {
        return ($value > 0.004 ? '+' : '').price_format($value);
    }

    public function shiftTimezone(): string
    {
        return Profile::get()->timezone ?: (string) config('app.timezone');
    }

    /** CashDrawerService::summary() with plain values only (Livewire-safe), times in the user's timezone. */
    protected function shiftSummaryFor(CashDrawer $drawer): array
    {
        $summary = app(CashDrawerService::class)->summary($drawer);
        $format = fn (?CarbonInterface $at): ?string => $at
            ?->copy()->setTimezone($this->shiftTimezone())->translatedFormat('j M Y, H:i');

        $summary['opened_at'] = $format($summary['opened_at']);
        $summary['closed_at'] = $format($summary['closed_at']);
        $summary['movements'] = array_map(
            fn (array $movement): array => [...$movement, 'created_at' => $format($movement['created_at'])],
            $summary['movements'],
        );

        return $summary;
    }
}
