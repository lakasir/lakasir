<?php

namespace App\Http\Controllers\MobileApp\Offline;

use App\Http\Controllers\Controller;
use App\Services\MobileApp\Offline\OfflineSnapshot;
use App\Services\MobileApp\Offline\OfflineSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /app/offline/sales: one queued sale from the offline till, replayed through
 * SellingService::checkout(). Sending the same client_reference again returns the stored
 * sale (200, status duplicate) instead of storing it twice. See OfflineSync for statuses.
 */
class SyncController extends Controller
{
    use GuardsTill;

    public function __invoke(Request $request, OfflineSync $sync): JsonResponse
    {
        $this->guardTill($request, OfflineSnapshot::allowed());

        $data = $request->validate([
            'client_reference' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9-]+$/'],
            'input' => ['required', 'array'],
            'input.products' => ['required', 'array', 'min:1'],
            'sold_at' => ['nullable', 'string', 'max:40'],
            'sent_at' => ['nullable', 'string', 'max:40'],
            'shift_id' => ['nullable', 'integer'],
            'server_cart_ids' => ['nullable', 'array'],
            'server_cart_ids.*' => ['integer'],
        ]);

        $result = $sync->replay(
            $data['client_reference'],
            (array) $request->input('input'),
            $data['sold_at'] ?? null,
            $data['sent_at'] ?? null,
            isset($data['shift_id']) ? (int) $data['shift_id'] : null,
            array_map('intval', $data['server_cart_ids'] ?? []),
        );

        return response()->json(collect($result)->except('http')->all(), $result['http'])
            ->header('Cache-Control', 'no-store, private');
    }
}
