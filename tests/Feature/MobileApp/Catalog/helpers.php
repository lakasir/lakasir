<?php

use App\Models\Company;
use App\Models\Tenants\Category;
use App\Models\Tenants\Product;
use App\Models\Tenants\User;

/**
 * A non-owner of the current company holding only the given permissions.
 */
function catalogLaneUser(array $permissions = [], string $email = 'catalog@toko.test'): User
{
    $user = User::create([
        'name' => 'Catalog',
        'email' => $email,
        'password' => bcrypt('password'),
    ]);
    $user->companies()->syncWithoutDetaching([Company::currentId() => ['is_owner' => false]]);

    if ($permissions !== []) {
        $user->givePermissionTo($permissions);
    }

    return $user->fresh();
}

function catalogLaneProduct(array $attributes = []): Product
{
    return Product::create(array_merge([
        'name' => 'Kopi Susu',
        'category_id' => Category::firstOrCreate(['name' => 'Minuman'])->id,
        'unit' => 'pcs',
        'stock' => 10,
        'initial_price' => 5000,
        'selling_price' => 8000,
        'type' => 'product',
    ], $attributes));
}
