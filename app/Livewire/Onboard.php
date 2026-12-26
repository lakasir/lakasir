<?php

namespace App\Livewire;

use App\Support\InterfacePreference;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.mobile-guest', ['wide' => true])]
class Onboard extends Component
{
    public string $mode = InterfacePreference::APP;

    public function mount(): void
    {
        $user = Auth::guard('web')->user();

        $this->mode = $user
            ? InterfacePreference::saved($user, InterfacePreference::APP)
            : (InterfacePreference::pending() ?? InterfacePreference::APP);
    }

    public function choose(string $mode): void
    {
        $this->mode = InterfacePreference::normalize($mode) ?? $this->mode;
    }

    public function proceed(): void
    {
        $mode = InterfacePreference::normalize($this->mode) ?? InterfacePreference::APP;
        $this->mode = $mode;

        $user = Auth::guard('web')->user();

        if ($user === null) {
            InterfacePreference::remember($mode);

            $this->redirect(InterfacePreference::login($mode));

            return;
        }

        InterfacePreference::save($user, $mode);
        InterfacePreference::remember($mode);

        $this->redirect(InterfacePreference::home($mode));
    }

    public function render()
    {
        return view('livewire.onboard', [
            'options' => InterfacePreference::options(),
        ])->title(__('Choose your interface'));
    }
}
