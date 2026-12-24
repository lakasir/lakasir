<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;

/**
 * Same web guard and session as the Filament panel, but a guest is sent to
 * the mobile app's own login page instead of /member/login.
 */
class AuthenticateMobileApp extends Middleware
{
    protected function redirectTo(Request $request): ?string
    {
        return $request->expectsJson() ? null : route('app.login');
    }
}
