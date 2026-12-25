<?php

namespace App\Services\MobileApp\Pos;

use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\Profile;
use App\Models\Tenants\Setting;
use App\Services\Tenants\CashDrawerService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The shift (cash drawer) for the mobile POS, the same rules as POS v2 (ManagesShift).
 * The drawer is store-wide: one open drawer shared by every cashier.
 */
class PosShift
{
    public function enabled(): bool
    {
        return (bool) Setting::get('cash_drawer_enabled', false);
    }

    public function openDrawer(): ?CashDrawer
    {
        return $this->enabled() ? CashDrawer::lastOpened()->first() : null;
    }

    /**
     * The store uses cash drawers and none is open: selling waits for the open-shift gate.
     */
    public function needsShift(): bool
    {
        return $this->enabled() && ! CashDrawer::lastOpened()->exists();
    }

    public function reminderEnabled(): bool
    {
        return $this->enabled() && CashDrawer::reminderHours() > 0;
    }

    /**
     * Open a shift with the counted starting cash. False when someone else already opened it.
     */
    public function open(float $cash): bool
    {
        return DB::transaction(function () use ($cash): bool {
            if (CashDrawer::lastOpened()->lockForUpdate()->exists()) {
                return false;
            }

            CashDrawer::create([
                'cash' => max(0, $cash),
                'opened_by' => auth()->id(),
            ]);

            return true;
        });
    }

    /**
     * Close the open drawer with the counted cash.
     *
     * @return array{drawer: CashDrawer, closed_elsewhere: bool}|null null when no shift is open
     */
    public function close(float $counted, ?int $drawerId = null): ?array
    {
        return DB::transaction(function () use ($counted, $drawerId): ?array {
            $drawer = $drawerId
                ? CashDrawer::lockForUpdate()->find($drawerId)
                : CashDrawer::lastOpened()->lockForUpdate()->first();

            if ($drawer === null) {
                return null;
            }

            $closedElsewhere = $drawer->closed_by !== null;
            if (! $closedElsewhere) {
                $drawer->update([
                    'closed_by' => auth()->id(),
                    'closed_at' => now(),
                    'counted_cash' => max(0, $counted),
                ]);
            }

            return [
                'drawer' => $drawer->fresh(),
                'closed_elsewhere' => $closedElsewhere,
            ];
        });
    }

    /**
     * Cash put in or taken out of the open drawer.
     *
     * @throws PosException no shift is open
     * @throws ValidationException
     */
    public function recordMovement(string $type, float $amount, string $reason): void
    {
        $drawer = $this->openDrawer();

        if ($drawer === null) {
            throw new PosException(__('No shift is open.'));
        }

        app(CashDrawerService::class)->recordMovement($drawer, [
            'type' => $type,
            'amount' => $amount,
            'reason' => $reason,
        ]);
    }

    /**
     * The reminder is quiet for the given minutes, counted from now.
     */
    public function snooze(int $minutes): void
    {
        CashDrawer::lastOpened()->first()?->update([
            'reminder_snoozed_until' => now()->addMinutes(max(5, min(240, $minutes))),
        ]);
    }

    public function openedLabel(?CashDrawer $drawer = null): ?string
    {
        $drawer ??= $this->openDrawer();

        if (! $drawer?->created_at) {
            return null;
        }

        $openedAt = Carbon::parse($drawer->created_at)->setTimezone($this->timezone());
        $time = $openedAt->isToday() ? $openedAt->format('H:i') : $openedAt->translatedFormat('j M, H:i');

        return __('Shift opened :time', ['time' => $time]);
    }

    /**
     * CashDrawerService::summary() with plain values, times in the user's timezone.
     *
     * @return array<string, mixed>
     */
    public function summary(CashDrawer $drawer): array
    {
        $summary = app(CashDrawerService::class)->summary($drawer);
        $format = fn (?CarbonInterface $at): ?string => $at
            ?->copy()->setTimezone($this->timezone())->translatedFormat('j M Y, H:i');

        $summary['opened_at'] = $format($summary['opened_at']);
        $summary['closed_at'] = $format($summary['closed_at']);
        $summary['movements'] = array_map(
            fn (array $movement): array => [
                ...$movement,
                'created_at' => $format($movement['created_at']),
            ],
            $summary['movements'],
        );

        return $summary;
    }

    /**
     * 'short' | 'over' | 'balanced' | null (not counted).
     */
    public function verdict(?float $difference): ?string
    {
        return match (true) {
            $difference === null => null,
            $difference < -0.004 => 'short',
            $difference > 0.004 => 'over',
            default => 'balanced',
        };
    }

    public function signedMoney(float $value): string
    {
        return ($value > 0.004 ? '+' : '').price_format($value);
    }

    public function timezone(): string
    {
        return Profile::get()->timezone ?: (string) config('app.timezone', 'UTC');
    }
}
