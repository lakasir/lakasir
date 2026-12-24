<?php

namespace App\Providers;

use App\Http\Middleware\AuthenticateMobileApp;
use App\Http\Middleware\IdentifyCompany;
use App\Http\Middleware\SetCurrentCompany;
use App\Http\Middleware\UseTenantPanel;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/**
 * The mobile-first app at /app: its routes (routes/app.php and every
 * routes/app/*.php), its JSON translations (lang/app/<module>/<locale>.json)
 * and the middleware Livewire must re-run on every component update.
 */
class MobileAppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/app.php'));

        foreach (glob(lang_path('app/*'), GLOB_ONLYDIR) ?: [] as $directory) {
            $this->loadJsonTranslationsFrom($directory);
        }

        Livewire::addPersistentMiddleware([
            IdentifyCompany::class,
            SetCurrentCompany::class,
            AuthenticateMobileApp::class,
            UseTenantPanel::class,
        ]);
    }
}
