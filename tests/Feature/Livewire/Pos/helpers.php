<?php

use App\Filament\Tenant\Pages\POS;
use App\Models\Tenants\Product;
use App\Models\Tenants\Setting;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

/**
 * Sign in as the seeded admin on the tenant panel, ready for Livewire::test(POS::class).
 */
function posActingAs(?User $user = null): User
{
    Setting::set('selling_method', 'fifo');
    Cache::clear();
    $user ??= User::first();
    actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    return $user;
}

/** A stocked product (stock 10, price 20.000, cost 10.000 unless overridden). */
function posProduct(array $attributes = []): Product
{
    return Product::factory()->create(array_merge([
        'initial_price' => 10000,
        'selling_price' => 20000,
        'stock' => 10,
    ], $attributes));
}

function posPage(): Testable
{
    return Livewire::test(POS::class);
}
