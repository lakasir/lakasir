<?php

use App\Models\Company;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\Product;
use App\Models\Tenants\Selling;
use App\Models\Tenants\User;

function salesLaneUser(string $email = 'kasir@toko.test', array $permissions = []): User
{
    $user = User::create([
        'name' => $email,
        'email' => $email,
        'password' => bcrypt('password'),
    ]);
    $user->companies()->syncWithoutDetaching([Company::currentId() => ['is_owner' => false]]);

    if ($permissions !== []) {
        $user->givePermissionTo($permissions);
    }

    return $user->fresh();
}

function salesLaneSelling(array $attributes = [], ?Product $product = null): Selling
{
    $selling = Selling::factory()->create(array_merge([
        'code' => 'SELL'.random_int(100000, 99999999),
        'date' => now(),
        'user_id' => User::firstOrFail()->id,
        'payed_money' => 50000,
        'money_changes' => 0,
        'total_price' => 50000,
        'total_qty' => 1,
        'total_discount_per_item' => 0,
        'discount_price' => 0,
        'is_paid' => true,
    ], $attributes));

    if (isset($attributes['user_id'])) {
        $selling->forceFill(['user_id' => $attributes['user_id']])->saveQuietly();
    }

    if ($product) {
        $selling->sellingDetails()->create([
            'product_id' => $product->id,
            'qty' => 2,
            'price' => 50000,
            'cost' => 30000,
            'discount_price' => 0,
        ]);
    }

    return $selling->fresh();
}

function salesLaneDrawer(array $attributes = []): CashDrawer
{
    return CashDrawer::create(array_merge([
        'cash' => 100000,
        'opened_by' => User::firstOrFail()->id,
    ], $attributes));
}
