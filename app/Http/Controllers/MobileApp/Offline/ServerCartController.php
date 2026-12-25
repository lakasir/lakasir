<?php

namespace App\Http\Controllers\MobileApp\Offline;

use App\Http\Controllers\Controller;
use App\Services\MobileApp\Offline\OfflineSnapshot;
use App\Services\MobileApp\Pos\PosCart;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /app/offline/cart/forget: the browser moved these server cart lines into its local cart
 * (the one-time migration, POS-STATE.md), so they are deleted here; the order resets once the
 * server cart is empty.
 */
class ServerCartController extends Controller
{
    public function __invoke(Request $request, PosCart $cart): JsonResponse
    {
        abort_unless(OfflineSnapshot::allowed(), 403);

        $data = $request->validate([
            'ids' => ['present', 'array', 'max:500'],
            'ids.*' => ['integer'],
        ]);

        $cart->forgetLines(array_map('intval', $data['ids']));

        return response()->json(['status' => 'ok'])->header('Cache-Control', 'no-store, private');
    }
}
