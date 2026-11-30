<?php

namespace App\Livewire;

use App\Filament\Tenant\Widgets\GettingStarted;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Livewire\Component;

/**
 * Spotlight tour over the sidebar entries the checklist points at. Steps come
 * from GettingStarted, so a cashier is walked to the cashier link and nothing
 * else. The overlay is Alpine; this component only supplies data and records
 * that the tour was finished.
 */
class OnboardingTour extends Component
{
    public function finish(): void
    {
        $user = Filament::auth()->user();

        if ($user instanceof User) {
            $user->forceFill(['onboarding_tour_finished_at' => now()])->save();
        }
    }

    public function render()
    {
        $user = Filament::auth()->user();

        $visible = $user instanceof User
            && $user->onboarding_tour_finished_at === null
            && request()->routeIs('filament.tenant.pages.dashboard');

        return view('livewire.onboarding-tour', [
            'visible' => $visible,
            'steps' => $visible ? $this->pendingSteps() : [],
        ]);
    }

    /**
     * Every step the user may take, not only the unfinished ones: the tour is a
     * walk through their sidebar, and a shop that already has products still
     * needs to point a new cashier at the cashier.
     *
     * @return array<int, array{label: string, description: string, target: string}>
     */
    private function pendingSteps(): array
    {
        return array_map(
            fn (array $step): array => [
                'label' => $step['label'],
                'description' => $step['description'],
                'target' => $step['target'],
            ],
            GettingStarted::steps(),
        );
    }
}
