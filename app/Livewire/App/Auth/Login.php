<?php

namespace App\Livewire\App\Auth;

use App\Models\Tenants\User;
use App\Support\InterfacePreference;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Sign in to the mobile app with the same web guard and credentials as
 * /member. Mirrors TenantLogin: the session starts in the user's preferred
 * company and the user gets a profile when they have none.
 */
#[Layout('components.layouts.mobile-guest')]
class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    public function mount(): void
    {
        if ($user = Auth::guard('web')->user()) {
            $mode = InterfacePreference::saved($user, InterfacePreference::APP);

            $this->redirect(InterfacePreference::home($mode));

            return;
        }

        if (app()->environment('demo')) {
            $this->email = 'demo@lakasir.com';
            $this->password = 'passwordsangatrahasia';
        }
    }

    public function authenticate(): void
    {
        $this->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ], [], [
            'email' => __('Email'),
            'password' => __('Password'),
        ]);

        $key = 'app-login:'.Str::lower($this->email).'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'email' => __('auth.throttle', [
                    'seconds' => $seconds,
                    'minutes' => ceil($seconds / 60),
                ]),
            ]);
        }

        if (! Auth::guard('web')->attempt([
            'email' => $this->email,
            'password' => $this->password,
        ], $this->remember)) {
            RateLimiter::hit($key);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        RateLimiter::clear($key);
        session()->regenerate();

        /** @var User $user */
        $user = Auth::guard('web')->user();

        if ($company = $user->preferredCompany()) {
            $company->makeCurrent();
            session()->put('company_id', $company->id);
        }

        $user->profile()->firstOrCreate(['user_id' => $user->getKey()], ['timezone' => 'Asia/Jakarta']);

        $mode = InterfacePreference::consume($user, InterfacePreference::APP);

        if ($mode === InterfacePreference::MEMBER) {
            $this->redirect(InterfacePreference::intended($mode) ?? InterfacePreference::home($mode));

            return;
        }

        $this->redirect($this->intendedUrl());
    }

    public function render()
    {
        return view('livewire.app.auth.login')->title(__('Sign in'));
    }

    /**
     * Only an /app URL is honoured: Filament stores its own intended URL in
     * the same session key, and signing in here must not land in /member.
     */
    private function intendedUrl(): string
    {
        $intended = session()->pull('url.intended');
        $path = $intended ? (string) parse_url($intended, PHP_URL_PATH) : '';

        return $path === '/app' || str_starts_with($path, '/app/') ? $intended : route('app.dashboard');
    }
}
