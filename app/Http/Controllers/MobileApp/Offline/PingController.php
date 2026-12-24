<?php

namespace App\Http\Controllers\MobileApp\Offline;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/**
 * GET /app/offline/ping: is the server reachable? navigator.onLine only knows about the
 * network interface; the till asks this before it leaves offline mode.
 */
class PingController extends Controller
{
    public function __invoke(): Response
    {
        return response()->noContent()->header('Cache-Control', 'no-store');
    }
}
