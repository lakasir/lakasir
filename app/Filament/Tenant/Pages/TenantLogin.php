<?php

namespace App\Filament\Tenant\Pages;

use App\Models\Tenants\Profile;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Filament\Http\Responses\Auth\LoginResponse;
use Filament\Pages\Auth\Login;

class TenantLogin extends Login
{
    public function authenticate(): ?LoginResponse
    {
        $loginResponse = parent::authenticate();
        /** @var User $user */
        $user = Filament::auth()->user();

        if ($company = $user->preferredCompany()) {
            $company->makeCurrent();
            session()->put('company_id', $company->id);
        }

        /** @var Profile $profile */
        $profile = $user->profile()->firstOrNew();
        if (! $profile->timezone) {
            $profile->fill(['timezone' => Profile::DEFAULT_TIMEZONE])->save();
        }

        return $loginResponse;
    }

    public function mount(): void
    {
        if (Filament::auth()->check()) {
            redirect()->intended(Filament::getUrl());
        }

        if (app()->environment('demo')) {
            $this->form->fill([
                'email' => 'demo@lakasir.com',
                'password' => 'passwordsangatrahasia',
            ]);
        }
    }
}
