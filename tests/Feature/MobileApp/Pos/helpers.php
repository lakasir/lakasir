<?php

use App\Features\PosV2;
use App\Models\Company;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Product;
use App\Models\Tenants\Setting;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Laravel\Pennant\Feature;
use Spatie\Permission\PermissionRegistrar;

use function Pest\Laravel\actingAs;

/**
 * Sign in for the mobile POS (owner by default) with the PosV2 flag on.
 */
function posLaneActingAs(?User $user = null): User
{
    Feature::activate(PosV2::class);
    Setting::set('selling_method', 'fifo');
    Cache::clear();
    $user ??= User::firstOrFail();
    actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    return $user;
}

/**
 * A non-owner of the current company with only the given permissions.
 */
function posLaneUser(array $permissions = ['create selling'], string $email = 'kasir-pos@toko.test'): User
{
    $user = User::create([
        'name' => 'Kasir POS',
        'email' => $email,
        'password' => bcrypt('password'),
    ]);
    $user->companies()->syncWithoutDetaching([Company::currentId() => ['is_owner' => false]]);

    if ($permissions !== []) {
        $user->givePermissionTo($permissions);
    }

    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Cache::clear();

    return $user->fresh();
}

/**
 * A stocked product (stock 10, price 20.000, cost 10.000 unless overridden).
 */
function posLaneProduct(array $attributes = []): Product
{
    return Product::factory()->create(array_merge([
        'initial_price' => 10000,
        'selling_price' => 20000,
        'stock' => 10,
    ], $attributes));
}

function posLaneMethod(array $flags = []): PaymentMethod
{
    return PaymentMethod::create(array_merge([
        'name' => 'Method',
        'is_cash' => false,
        'is_debit' => false,
        'is_credit' => false,
        'is_wallet' => false,
        'is_qris' => false,
    ], $flags));
}
