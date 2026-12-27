<?php

namespace App\Livewire;

use App\Support\InterfacePreference;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.mobile-guest', ['wide' => true])]
class Onboard extends Component
{
    public string $mode = InterfacePreference::APP;

    public bool $remember = false;

    #[Url]
    public ?string $from = null;

    public function mount(): void
    {
        $user = Auth::guard('web')->user();

        if ($user !== null && $user->preferred_interface !== null && $this->from != 'setting') {
            $this->redirect(InterfacePreference::home($user->preferred_interface));
        }

        $this->mode = (InterfacePreference::pending() ?? InterfacePreference::APP);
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
            InterfacePreference::remember($mode, $this->remember);

            $this->redirect(InterfacePreference::login($mode));

            return;
        }

        InterfacePreference::save($user, $mode);
        InterfacePreference::remember($mode, $this->remember);

        $this->redirect(InterfacePreference::home($mode));
    }

    public function render()
    {
        return view('livewire.onboard', [
            'options' => InterfacePreference::options(),
        ])->title(__('Choose your interface'));
    }
}
