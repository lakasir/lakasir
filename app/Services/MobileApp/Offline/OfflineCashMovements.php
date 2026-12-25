<?php

namespace App\Services\MobileApp\Offline;

use App\Features\PosV2;
use App\Livewire\App\Support\Access;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\CashMovement;
use App\Services\MobileApp\Pos\PosShift;
use App\Services\Tenants\CashDrawerService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Cash in / out of the local-first till (online right away, offline from the outbox), through
 * CashDrawerService::recordMovement() like every other cash movement. The till's client reference
 * is stored on the movement, so the same movement sent twice is stored once. A movement belongs to
 * the shift that was open on the till: when that shift is closed it is refused, never moved into
 * another shift.
 *
 * Statuses: synced (201), duplicate (200), rejected (422).
 */
class OfflineCashMovements
{
    public const PERMISSIONS = [
        OfflineSnapshot::PERMISSION,
        'movement cash drawer',
    ];

    public function __construct(private CashDrawerService $drawers, private PosShift $shift) {}

    public static function allowed(): bool
    {
        return Access::allows(self::PERMISSIONS, PosV2::class);
    }

    /**
     * @param  array{type: string, amount: float|int|string, reason: string}  $data
     * @return array{status: string, http: int, movement?: array<string, mixed>, errors?: array<string, list<string>>, message?: string}
     */
    public function record(string $reference, array $data, ?int $shiftId = null, ?string $createdAt = null): array
    {
        $existing = $this->existing($reference);
        if ($existing) {
            return $this->stored('duplicate', 200, $existing);
        }

        $drawer = $shiftId !== null ? CashDrawer::query()->find($shiftId) : $this->shift->openDrawer();
        if ($drawer === null) {
            return $this->refused(['cash_drawer' => [__('No shift is open.')]]);
        }

        try {
            $movement = $this->drawers->recordMovement($drawer, $data, $reference, $this->movedAt($createdAt));
        } catch (ValidationException $e) {
            $errors = $e->errors();

            return $this->refused(
                isset($errors['cash_drawer']) ? ['cash_drawer' => [__('The shift of this cash movement is closed.')]] : $errors,
            );
        } catch (UniqueConstraintViolationException $e) {
            $existing = $this->existing($reference);
            if (! $existing) {
                throw $e;
            }

            return $this->stored('duplicate', 200, $existing);
        }

        return $movement->wasRecentlyCreated
            ? $this->stored('synced', 201, $movement)
            : $this->stored('duplicate', 200, $movement);
    }

    public function existing(string $reference): ?CashMovement
    {
        return CashMovement::query()->where('client_reference', $reference)->first();
    }

    private function movedAt(?string $createdAt): ?Carbon
    {
        if ($createdAt === null || trim($createdAt) === '') {
            return null;
        }

        try {
            return Carbon::parse($createdAt)->setTimezone((string) config('app.timezone', 'UTC'));
        } catch (Throwable) {
            return null;
        }
    }

    private function stored(string $status, int $http, CashMovement $movement): array
    {
        return [
            'status' => $status,
            'http' => $http,
            'movement' => [
                'id' => $movement->id,
                'shift_id' => (int) $movement->cash_drawer_id,
                'type' => $movement->type->value,
                'amount' => (float) $movement->amount,
                'reason' => (string) $movement->reason,
                'created_at' => $movement->created_at?->toIso8601String(),
            ],
        ];
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    private function refused(array $errors): array
    {
        return [
            'status' => 'rejected',
            'http' => 422,
            'errors' => $errors,
            'message' => (string) (collect($errors)->flatten()->first() ?? __('The cash movement was not accepted')),
        ];
    }
}
