<?php

namespace App\Http\Controllers\MobileApp\Offline;

use App\Enums\CashMovementType;
use App\Http\Controllers\Controller;
use App\Services\MobileApp\Offline\OfflineCashMovements;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * POST /app/offline/cash-movements: one cash in / out of the local-first till, sent right away
 * while online and from the outbox otherwise. The same client_reference again returns the stored
 * movement (200, duplicate). A closed shift refuses it (422, rejected). See OfflineCashMovements.
 */
class CashMovementController extends Controller
{
    use GuardsTill;

    public function __invoke(Request $request, OfflineCashMovements $movements): JsonResponse
    {
        $this->guardTill($request, OfflineCashMovements::allowed());

        $data = $request->validate([
            'client_reference' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9-]+$/'],
            'type' => ['required', Rule::enum(CashMovementType::class)],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'max:255'],
            'created_at' => ['nullable', 'string', 'max:40'],
            'sent_at' => ['nullable', 'string', 'max:40'],
            'shift_id' => ['nullable', 'integer'],
        ]);

        $result = $movements->record(
            $data['client_reference'],
            [
                'type' => $data['type'],
                'amount' => $data['amount'],
                'reason' => $data['reason'],
            ],
            isset($data['shift_id']) ? (int) $data['shift_id'] : null,
            $data['created_at'] ?? null,
            $data['sent_at'] ?? null,
        );

        return response()->json(collect($result)->except('http')->all(), $result['http'])
            ->header('Cache-Control', 'no-store, private');
    }
}
