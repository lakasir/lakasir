<?php

namespace App\Http\Controllers\MobileApp\Offline;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/**
 * GET /app/offline: the page the service worker falls back to when an /app page is not
 * cached and there is no network. It carries no session data: the offline till reads its
 * scope and data from the device (IndexedDB) and sells from there.
 */
class OfflinePageController extends Controller
{
    public function __invoke(): Response
    {
        return response()->view('mobile.offline.page')->header('Cache-Control', 'no-cache');
    }
}
