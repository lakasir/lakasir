<?php

namespace App\Livewire\App;

use App\Livewire\App\Concerns\AuthorizesScreen;
use App\Livewire\App\Concerns\ControlsSheets;
use App\Livewire\App\Concerns\DispatchesToasts;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Base of every full-page screen in the mobile app: mobile layout, screen
 * gate (`$permission`, `$feature`), toasts and sheets.
 */
#[Layout('components.layouts.mobile')]
abstract class Screen extends Component
{
    use AuthorizesScreen;
    use ControlsSheets;
    use DispatchesToasts;

    /** @var string|array<int, string>|null all required */
    protected string|array|null $permission = null;

    /** @var class-string|null Pennant feature */
    protected ?string $feature = null;
}
