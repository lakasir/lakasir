<?php

namespace App\Filament\Tenant\Pages;

use App\Models\Tenants\User;
use App\Support\InterfacePreference;
use Filament\Facades\Filament;
use Filament\Http\Responses\Auth\Contracts\LoginResponse;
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
        if ($user = Filament::auth()->user()) {
            $mode = InterfacePreference::saved($user);

            $this->redirect(InterfacePreference::intended($mode) ?? InterfacePreference::home($mode));

            return;
        }

        if (app()->environment('demo')) {
            $this->form->fill([
                'email' => 'demo@lakasir.com',
                'password' => 'passwordsangatrahasia',
            ]);
        }
    }
}
