<?php

namespace App\Livewire\App\Companies;

use App\Livewire\App\Screen;
use App\Models\Company;
use App\Models\Tenants\User;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * The mobile counterpart of App\Livewire\ShopSwitcher: the picked shop goes
 * into the session, which SetCurrentCompany honours on the next request.
 */
class Switcher extends Screen
{
    #[Computed]
    public function companies(): Collection
    {
        $user = auth()->user();

        return $user instanceof User ? $user->companies()->orderBy('name')->get() : collect();
    }

    public function currentId(): ?int
    {
        return Company::currentId();
    }

    public function switchTo(int $companyId): void
    {
        $user = auth()->user();
        $company = $user instanceof User ? $user->companies()->find($companyId) : null;

        if (! $company || ! $company->enabled) {
            $this->toastError(__('This shop is not available.'));

            return;
        }

        session()->put('company_id', $company->id);

        $this->flashToast(__('Switched to :name', ['name' => $company->name]));
        $this->redirect(route('app.dashboard'), navigate: false);
    }

    public function render()
    {
        return view('livewire.app.companies.switcher')->title(__('Switch shop'));
    }
}
