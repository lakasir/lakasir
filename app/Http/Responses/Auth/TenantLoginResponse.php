<?php

namespace App\Http\Responses\Auth;

use App\Models\Tenants\User;
use App\Support\InterfacePreference;
use Filament\Facades\Filament;
use Filament\Http\Responses\Auth\Contracts\LoginResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cookie;
use Livewire\Features\SupportRedirects\Redirector;

/**
 * Sends a person who signed in at /member/login to the interface they chose
 * on /onboard, which may well be the mobile app instead of the panel.
 */
class TenantLoginResponse implements LoginResponse
{
    public function toResponse($request): RedirectResponse|Redirector
    {
        /** @var User $user */
        $user = Filament::auth()->user();

        $mode = InterfacePreference::consume($user, InterfacePreference::MEMBER);

        return redirect()->to(InterfacePreference::intended($mode) ?? InterfacePreference::home($mode));
    }
}
