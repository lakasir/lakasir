<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetApiCompany;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Tenants\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Laravel\Pennant\Feature;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class AuthenticatedSessionController extends Controller
{
    public function store(LoginRequest $request)
    {
        $request->authenticate();
        /** @var User $user */
        $user = $request->user();

        try {
            SetApiCompany::enter($request, $user);
        } catch (HttpExceptionInterface $e) {
            $this->logoutSession($request);

            throw $e;
        }

        $token = $request->user()->createToken($user->getRememberTokenName());

        return response()->json([
            'success' => true,
            'message' => 'Yay! success to login',
            'data' => array_merge($user->toArray(), [
                'token' => $token->plainTextToken,
                'permissions' => $user->getAllPermissions()
                    ->filter(fn ($permission): bool => $permission->guard_name === 'sanctum')
                    ->pluck('name')
                    ->values()
                    ->toArray(),
                'features' => Feature::all(),
            ]),
        ]);
    }

    public function destroy(Request $request): Response
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        $this->logoutSession($request);

        return response()->noContent();
    }

    private function logoutSession(Request $request): void
    {
        Auth::guard('web')->logout();

        if (! $request->hasSession()) {
            return;
        }

        $request->session()->invalidate();

        $request->session()->regenerateToken();
    }
}
