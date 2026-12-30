<?php

namespace App\Http\Controllers\MobileApp\Offline;

use App\Services\MobileApp\Offline\OfflineSnapshot;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

/**
 * The gate of the three endpoints a till writes to. The till names the user and shop its data belongs to
 * (OfflineSnapshot::scope()); when the session is another one the request is refused (409, scope) and the
 * till keeps the record. The JSON status tells the till this answer comes from the app, not from a proxy.
 */
trait GuardsTill
{
    private function guardTill(Request $request, bool $allowed): void
    {
        if (! hash_equals(OfflineSnapshot::scope(), (string) $request->input('scope'))) {
            $this->refuse(409, 'scope', __('Another user or shop is signed in. Reload the page.'));
        }

        if (! $allowed) {
            $this->refuse(403, 'forbidden', __('You are not allowed to do this.'));
        }
    }

    private function refuse(int $http, string $status, string $message): never
    {
        throw new HttpResponseException(response()->json([
            'status' => $status,
            'message' => $message,
        ], $http)->header('Cache-Control', 'no-store, private'));
    }
}
