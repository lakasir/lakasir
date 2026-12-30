<?php

use App\Features\PosV2;
use App\Models\Company;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Product;
use App\Models\Tenants\Setting;
use App\Models\Tenants\User;
use App\Services\MobileApp\Offline\OfflineSnapshot;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Laravel\Pennant\Feature;
use Spatie\Permission\PermissionRegistrar;

use function Pest\Laravel\actingAs;

function offlineLaneActingAs(?User $user = null): User
{
    Feature::activate(PosV2::class);
    Setting::set('selling_method', 'fifo');
    Cache::clear();
    $user ??= User::firstOrFail();
    actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    return $user;
}

function offlineLaneUser(array $permissions = ['create selling'], string $email = 'kasir-offline@toko.test'): User
{
    $user = User::create([
        'name' => 'Kasir Offline',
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

function offlineLaneProduct(array $attributes = []): Product
{
    return Product::factory()->create(array_merge([
        'initial_price' => 10000,
        'selling_price' => 20000,
        'stock' => 10,
    ], $attributes));
}

/**
 * A line of the cashier's /member cart (cart_items).
 */
function offlineLaneCartItem(Product $product, float $qty): CartItem
{
    return CartItem::create([
        'product_id' => $product->id,
        'user_id' => auth()->id(),
        'qty' => $qty,
        'price' => (float) $product->selling_price * $qty,
    ]);
}

function offlineLaneMethod(array $flags = []): PaymentMethod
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

/**
 * The body the offline till posts for one queued sale (resources/js/mobile/offline/store.js).
 */
function offlineLaneSale(Product $product, PaymentMethod $method, array $input = [], array $envelope = []): array
{
    return array_merge([
        'client_reference' => 'c0ffee00-0000-4000-8000-000000000001',
        'scope' => OfflineSnapshot::scope(),
        'sold_at' => now()->subMinutes(30)->toIso8601String(),
        'shift_id' => null,
        'server_cart_ids' => [],
        'input' => array_merge([
            'products' => [['product_id' => $product->id, 'qty' => 2, 'discount_price' => 0]],
            'member_id' => null,
            'table_id' => null,
            'discount_price' => 0,
            'voucher' => null,
            'note' => null,
            'friend_price' => false,
            'channel' => 'direct',
            'payment_method_id' => $method->id,
            'payed_money' => 50000,
            'expected_total' => 40000,
        ], $input),
    ], $envelope);
}
