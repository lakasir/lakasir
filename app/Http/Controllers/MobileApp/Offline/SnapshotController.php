<?php

namespace App\Http\Controllers\MobileApp\Offline;

use App\Http\Controllers\Controller;
use App\Services\MobileApp\Offline\OfflineSnapshot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /app/offline/snapshot?version=…: the offline till's data. A till that already
 * holds the current version gets {unchanged: true} instead of the whole catalog.
 * Same gate as the cashier (create selling + PosV2).
 */
class SnapshotController extends Controller
{
    public function __invoke(Request $request, OfflineSnapshot $snapshot): JsonResponse
    {
        abort_unless(OfflineSnapshot::allowed(), 403);

        $version = $snapshot->version();
        $meta = [
            'version' => $version,
            'csrf_token' => csrf_token(),
            'scope' => OfflineSnapshot::scope(),
            'shift' => $snapshot->shift(),
        ];

        $body = $request->query('version') === $version
            ? [
                'unchanged' => true,
                ...$meta,
            ]
            : [
                'unchanged' => false,
                ...$snapshot->payload(),
                ...$meta,
            ];

        return response()->json($body)->header('Cache-Control', 'no-store, private');
    }
}
