<?php

namespace App\Livewire\App\Dashboard;

use App\Livewire\App\Screen;
use App\Livewire\App\Support\Menu;
use App\Models\Company;
use App\Models\Tenants\User;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Computed;

/**
 * Every module the user may open, grouped (see Support\Menu).
 */
class More extends Screen
{
    #[Computed]
    public function groups(): array
    {
        return Menu::groups();
    }

    public function canSwitchShop(): bool
    {
        $user = auth()->user();

        return $user instanceof User && Route::has('app.shops.switch') && $user->companies()->count() > 1;
    }

    public function render()
    {
        return view('livewire.app.dashboard.more', [
            'user' => auth()->user(),
            'company' => Company::getCurrent(),
        ])->title(__('More'));
    }
}
