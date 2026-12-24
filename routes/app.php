<?php

use App\Http\Controllers\MobileApp\LogoutController;
use App\Http\Middleware\AuthenticateMobileApp;
use App\Http\Middleware\EncryptCookies;
use App\Http\Middleware\IdentifyCompany;
use App\Http\Middleware\LocalizationMiddleware;
use App\Http\Middleware\SetCurrentCompany;
use App\Http\Middleware\UseTenantPanel;
use App\Http\Middleware\VerifyCsrfToken;
use App\Livewire\App\Auth\Login;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
 * The mobile-first app. Same middleware order as the Filament tenant panel
 * (TenantPanelProvider::getMiddleware), so the company and the locale are
 * resolved the same way. Each module owns one file in routes/app/.
 */
Route::middleware([
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    AuthenticateSession::class,
    ShareErrorsFromSession::class,
    VerifyCsrfToken::class,
    SubstituteBindings::class,
    IdentifyCompany::class,
    SetCurrentCompany::class,
    LocalizationMiddleware::class,
    UseTenantPanel::class,
])
    ->prefix('app')
    ->name('app.')
    ->group(function () {
        Route::get('login', Login::class)->name('login');

        Route::middleware(AuthenticateMobileApp::class.':web')->group(function () {
            Route::post('logout', LogoutController::class)->name('logout');

            foreach (glob(__DIR__.'/app/*.php') ?: [] as $file) {
                require $file;
            }
        });
    });
