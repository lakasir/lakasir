<?php

use App\Models\Company;
use App\Models\Tenants\Category;
use App\Models\Tenants\Member;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Product;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Receivable;
use App\Models\Tenants\ReceivableItem;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Supplier;
use App\Models\Tenants\User;

function purchasingLaneUser(string $email = 'staff@toko.test', array $permissions = []): User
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

function purchasingLaneOwner(): User
{
    return User::firstOrFail();
}

function purchasingLanePaymentMethod(): PaymentMethod
{
    return PaymentMethod::query()->where('is_credit', false)->first()
        ?? PaymentMethod::create([
            'name' => 'Cash',
            'is_credit' => false,
        ]);
}

function purchasingLaneProduct(array $attributes = []): Product
{
    return Product::factory()->create(array_merge([
        'category_id' => Category::factory()->create()->id,
        'name' => 'Kopi Bubuk',
        'initial_price' => 5000,
        'selling_price' => 8000,
        'stock' => 0,
        'is_non_stock' => false,
        'type' => 'product',
    ], $attributes));
}

function purchasingLanePurchasing(array $attributes = []): Purchasing
{
    $supplier = $attributes['supplier'] ?? Supplier::create([
        'name' => 'PT Sumber',
        'phone_number' => '081234567890',
    ]);
    unset($attributes['supplier']);

    return Purchasing::create(array_merge([
        'supplier_id' => $supplier->getKey(),
        'payment_method_id' => purchasingLanePaymentMethod()->getKey(),
        'user_id' => purchasingLaneOwner()->getKey(),
        'number' => 'PO-TEST-'.uniqid(),
        'date' => now()->toDateString(),
        'due_date' => now()->addWeek()->toDateString(),
        'total_initial_price' => 0,
        'total_selling_price' => 0,
    ], $attributes));
}

function purchasingLaneReceivable(array $attributes = [], string $memberName = 'Budi Piutang'): Receivable
{
    $member = Member::factory()->create(['name' => $memberName]);
    $selling = Selling::factory()->create([
        'member_id' => $member->getKey(),
        'payed_money' => 0,
        'money_changes' => 0,
        'total_price' => 100000,
        'total_qty' => 2,
        'payment_method_id' => purchasingLanePaymentMethod()->getKey(),
        'code' => 'INV-'.uniqid(),
    ]);

    $receivable = Receivable::create(array_merge([
        'member_id' => $member->getKey(),
        'selling_id' => $selling->getKey(),
        'total_receivable' => 100000,
        'rest_receivable' => 100000,
        'due_date' => now()->addWeek()->toDateString(),
        'status' => false,
    ], $attributes));

    ReceivableItem::create([
        'receivable_id' => $receivable->getKey(),
        'product_id' => purchasingLaneProduct(['name' => 'Gula Pasir'])->getKey(),
        'amount' => 2,
        'price' => 50000,
        'subtotal' => 100000,
    ]);

    return $receivable;
}
