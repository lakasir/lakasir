<?php

use App\Models\Tenants\Category;
use App\Models\Tenants\Product;

function formsIntegrationProduct(array $attributes = []): Product
{
    return Product::create(array_merge([
        'name' => 'Kopi Bubuk',
        'category_id' => Category::firstOrCreate(['name' => 'Minuman'])->id,
        'unit' => 'pcs',
        'stock' => 0,
        'initial_price' => 5000,
        'selling_price' => 8000,
        'type' => 'product',
    ], $attributes));
}
