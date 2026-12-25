<?php

use App\Models\Company;
use App\Models\Tenants\Member;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Selling;
use App\Models\Tenants\User;

function selectionLaneOwner(): User
{
    return User::firstOrFail();
}

function selectionLaneStaff(string $email, array $permissions = []): User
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

function selectionLaneSelling(array $attributes = []): Selling
{
    return Selling::factory()->create(array_merge([
        'code' => 'SEL'.random_int(100000, 99999999),
        'date' => now(),
        'user_id' => selectionLaneOwner()->id,
        'member_id' => null,
        'payment_method_id' => PaymentMethod::query()->value('id'),
        'payed_money' => 50000,
        'money_changes' => 0,
        'total_price' => 50000,
        'total_qty' => 1,
        'total_discount_per_item' => 0,
        'discount_price' => 0,
        'is_paid' => true,
    ], $attributes));
}

function selectionLaneMemberInUse(string $name): Member
{
    $member = Member::create([
        'name' => $name,
        'code' => 'M-'.uniqid(),
    ]);
    selectionLaneSelling(['member_id' => $member->id]);

    return $member;
}
