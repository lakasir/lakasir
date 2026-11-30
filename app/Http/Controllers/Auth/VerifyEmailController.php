<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Tenants\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VerifyEmailController extends Controller
{
    /**
     * Mark the user named by a signed link as verified. The route is signed,
     * so the id/hash pair in the URL is the only thing that can reach here;
     * the account does not need a session.
     */
    public function __invoke(Request $request): RedirectResponse
    {
        $login = redirect()->intended(config('app.frontend_url').'/auth/login');

        $user = User::find($request->route('id'));

        if (! $user || ! hash_equals(sha1($user->getEmailForVerification()), (string) $request->route('hash'))) {
            abort(403);
        }

        if ($user->hasVerifiedEmail()) {
            return $login;
        }

        if ($user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return $login;
    }
}
