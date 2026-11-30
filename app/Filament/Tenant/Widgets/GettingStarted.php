<?php

namespace App\Filament\Tenant\Widgets;

use App\Filament\Tenant\Pages\Cashier;
use App\Filament\Tenant\Resources\MemberResource;
use App\Filament\Tenant\Resources\ProductResource;
use App\Models\Tenants\Member;
use App\Models\Tenants\Product;
use App\Models\Tenants\Selling;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;

/**
 * First-run checklist. Steps are gated by the same permissions as the pages
 * they link to, so an owner-created cashier sees the sale step and nothing
 * they cannot open. Completion is derived from the data, dismissal is one
 * timestamp per user.
 */
class GettingStarted extends Widget
{
    protected static string $view = 'filament.tenant.widgets.getting-started';

    protected static bool $isLazy = false;

    protected static ?int $sort = -10;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $steps = static::steps();

        return $steps !== [] && in_array(false, array_column($steps, 'done'), true);
    }

    /**
     * @return array<int, array{label: string, description: string, url: string, target: string, done: bool}>
     */
    public static function steps(): array
    {
        $user = Filament::auth()->user();

        if (! $user instanceof User || $user->onboarding_dismissed_at !== null) {
            return [];
        }

        return array_values(array_filter([
            $user->can('create product') ? [
                'label' => __('Add your first product'),
                'description' => __('Price and stock live on the product a sale draws from.'),
                'url' => ProductResource::getUrl('create'),
                'target' => ProductResource::getUrl('index'),
                'done' => Product::exists(),
            ] : null,
            $user->can('create member') ? [
                'label' => __('Add a member'),
                'description' => __('Optional, for member prices and receivables.'),
                'url' => MemberResource::getUrl('create'),
                'target' => MemberResource::getUrl('index'),
                'done' => Member::exists(),
            ] : null,
            $user->can('create selling') ? [
                'label' => __('Ring up your first sale'),
                'description' => __('Open the cashier, pick a product and take the payment.'),
                'url' => Cashier::getUrl(),
                'target' => Cashier::getUrl(),
                'done' => Selling::where('user_id', $user->getKey())->exists(),
            ] : null,
        ]));
    }

    public function dismiss(): void
    {
        $user = Filament::auth()->user();

        if ($user instanceof User) {
            $user->forceFill(['onboarding_dismissed_at' => now()])->save();
        }
    }

    protected function getViewData(): array
    {
        return ['steps' => static::steps()];
    }
}
