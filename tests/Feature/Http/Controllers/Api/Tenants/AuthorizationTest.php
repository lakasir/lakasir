<?php

use App\Models\Company;
use App\Models\Tenants\Member;
use App\Models\Tenants\Supplier;
use App\Models\Tenants\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

/**
 * A cashier: a member of the shop, signed in, with no permissions. Membership
 * matters: the API refuses a user who belongs to no shop before any permission
 * check runs.
 */
function cashier(): User
{
    $cashier = User::create([
        'email' => 'cashier@mail.com',
        'password' => bcrypt('password'),
    ]);

    $cashier->companies()->attach(Company::currentId());

    return $cashier;
}

test('suppliers need a supplier permission', function () {
    $user = cashier();
    $supplier = Supplier::create(['name' => 'PT Sumber']);

    actingAs($user)->getJson('/api/master/supplier')->assertForbidden();
    actingAs($user)->getJson("/api/master/supplier/{$supplier->id}")->assertForbidden();
    actingAs($user)->postJson('/api/master/supplier', ['name' => 'Baru'])->assertForbidden();
    actingAs($user)->putJson("/api/master/supplier/{$supplier->id}", ['name' => 'Baru'])->assertForbidden();
    actingAs($user)->deleteJson("/api/master/supplier/{$supplier->id}")->assertForbidden();

    $owner = User::first();
    actingAs($owner)->getJson('/api/master/supplier')->assertOk();
    actingAs($owner)->deleteJson("/api/master/supplier/{$supplier->id}")->assertOk();
});

test('settings need a setting permission', function () {
    $user = cashier();
    $owner = User::first();

    actingAs($user)->getJson('/api/setting/all')->assertForbidden();
    actingAs($user)->postJson('/api/setting', ['key' => 'default_tax', 'value' => 11])->assertForbidden();

    actingAs($owner)->getJson('/api/setting/all')->assertOk();
    actingAs($owner)->postJson('/api/setting', ['key' => 'default_tax', 'value' => 11])->assertOk();
});

test('the dashboard totals need a revenue permission', function () {
    $user = cashier();
    $owner = User::first();

    // The time zone comes from the cashier's profile on the web app.
    $owner->profile()->updateOrCreate(['user_id' => $owner->id], ['timezone' => 'Asia/Jakarta']);

    foreach (['total-revenue', 'total-gross-profit', 'total-sales'] as $metric) {
        actingAs($user)->getJson("/api/transaction/dashboard/{$metric}")->assertForbidden();
        actingAs($owner)->getJson("/api/transaction/dashboard/{$metric}?timezone=Asia/Jakarta")->assertOk();
    }
});

test('about is readable by anyone signed in but only updatable with the permission', function () {
    $user = cashier();
    $owner = User::first();

    actingAs($user)->getJson('/api/about')->assertOk();
    actingAs($user)
        ->putJson('/api/about', ['business_type' => 'retail', 'shop_name' => 'Curang'])
        ->assertForbidden();

    actingAs($owner)
        ->putJson('/api/about', ['business_type' => 'retail', 'shop_name' => 'Toko Testing'])
        ->assertOk();
});

test('a cashier cannot stamp a row into another shop', function () {
    $owner = User::first();
    $shop = Company::currentId();

    $other = mockCompany('Toko Sebelah');
    Company::find($shop)->makeCurrent();

    actingAs($owner)->postJson('/api/master/member', [
        'name' => 'Budi',
        'email' => 'budi@toko.test',
        'company_id' => $other->id,
    ])->assertOk();

    expect(Member::withoutGlobalScopes()->where('company_id', $other->id)->exists())
        ->toBeFalse();

    actingAs($owner)->postJson('/api/master/supplier', [
        'name' => 'PT Sumber',
        'company_id' => $other->id,
    ])->assertOk();

    expect(Supplier::withoutGlobalScopes()->where('company_id', $other->id)->exists())
        ->toBeFalse();
});

test('the fcm token endpoint only writes the token', function () {
    $user = cashier();

    actingAs($user)->postJson('/api/register-fcm-token', [
        'fcm_token' => 'token-baru',
        'email' => 'pindah@jahat.test',
        'password' => bcrypt('diambilalih'),
    ])->assertOk();

    $user->refresh();

    expect($user->fcm_token)->toBe('token-baru')
        ->and($user->email)->toBe('cashier@mail.com')
        ->and(Hash::check('diambilalih', $user->password))->toBeFalse();
});

test('an owner cannot edit another owner', function () {
    $shop = Company::currentId();

    $first = User::firstOrFail();
    $first->companies()->updateExistingPivot($shop, ['is_owner' => true]);

    $second = User::create([
        'name' => 'Pemilik Lain',
        'email' => 'pemilik@lain.test',
        'password' => bcrypt('password'),
    ]);
    $second->companies()->syncWithoutDetaching([$shop => ['is_owner' => true]]);

    expect(Gate::forUser($first->fresh())->allows('update', $second))->toBeFalse();
});
