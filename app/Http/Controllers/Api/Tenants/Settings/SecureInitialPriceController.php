<?php

namespace App\Http\Controllers\Api\Tenants\Settings;

use App\Http\Controllers\Controller;
use App\Models\Tenants\Setting;
use App\Services\Tenants\InitialPriceLock;
use Illuminate\Http\Request;

class SecureInitialPriceController extends Controller
{
    public function store(Request $request)
    {
        if (! Setting::get('secure_initial_price_enabled', false)) {
            return $this->buildResponse()
                ->setMessage('secure initial price is not enabled')
                ->setCode(403)
                ->present();
        }

        if (! auth()->user()->isOwner()) {
            return $this->buildResponse()
                ->setMessage('only the shop owner can set the secure initial price password')
                ->setCode(403)
                ->present();
        }

        $this->validate($request, [
            'old_password' => ['nullable', 'string'],
            'password' => ['required', 'string', 'confirmed'],
        ]);

        if ($request->filled('old_password')) {
            if (! InitialPriceLock::hasPassword()) {
                return $this->buildResponse()
                    ->setMessage('secure initial price password has not been set')
                    ->setCode(403)
                    ->present();
            }

            if ($refusal = InitialPriceLock::countAttempt(auth()->user())) {
                return $this->buildResponse()
                    ->setMessage($refusal)
                    ->setCode(403)
                    ->present();
            }

            if (! InitialPriceLock::matches(auth()->user(), $request->old_password)) {
                return $this->buildResponse()
                    ->setMessage('old password is not valid')
                    ->setCode(403)
                    ->present();
            }

            InitialPriceLock::clearAttempts(auth()->user());
            InitialPriceLock::setPassword(auth()->user(), $request->password);

            return $this->buildResponse()
                ->setMessage('secure initial price password has been updated')
                ->present();
        }

        if (InitialPriceLock::hasPassword()) {
            return $this->buildResponse()
                ->setMessage('secure initial price password has already been set')
                ->setCode(403)
                ->present();
        }

        InitialPriceLock::setPassword(auth()->user(), $request->password);

        return $this->buildResponse()
            ->setMessage('secure initial price password has been set')
            ->present();
    }

    public function verify(Request $request)
    {
        if (! Setting::get('secure_initial_price_enabled', false)) {
            return $this->buildResponse()
                ->setMessage('secure initial price is not enabled')
                ->setCode(403)
                ->present();
        }

        $this->validate($request, [
            'password' => ['required', 'string'],
        ]);

        if ($refusal = InitialPriceLock::countAttempt(auth()->user())) {
            return $this->buildResponse()
                ->setMessage($refusal)
                ->setCode(403)
                ->present();
        }

        if (! InitialPriceLock::matches(auth()->user(), $request->password)) {
            return $this->buildResponse()
                ->setMessage('secure initial price password is not valid')
                ->setCode(403)
                ->present();
        }

        InitialPriceLock::clearAttempts(auth()->user());

        return $this->buildResponse()
            ->setMessage('secure initial price password is valid')
            ->present();
    }
}
