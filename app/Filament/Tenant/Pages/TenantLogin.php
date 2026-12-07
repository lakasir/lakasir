<?php

namespace App\Filament\Tenant\Pages;

use App\Models\Company;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Filament\Http\Responses\Auth\LoginResponse;
use Filament\Pages\Auth\Login;

class TenantLogin extends Login
{
    public function authenticate(): ?LoginResponse
    {
        $requestedCompany = Company::getCurrent();

        $loginResponse = parent::authenticate();

        if ($loginResponse === null) {
            return null;
        }

        /** @var User $user */
        $user = Filament::auth()->user();

        if ($requestedCompany && ! $user->companies()->whereKey($requestedCompany->getKey())->exists()) {
            Filament::auth()->logout();

            $this->throwFailureValidationException();
        }

        if ($company = $user->preferredCompany()) {
            $company->makeCurrent();
            session()->put('company_id', $company->id);
        }

        $user->profile()->updateOrCreate(
            [
                'user_id' => $user->getKey(),
            ],
            [
                'timezone' => 'Asia/Jakarta',
            ]
        );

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
