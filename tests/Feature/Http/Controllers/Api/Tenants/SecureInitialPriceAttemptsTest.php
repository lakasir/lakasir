<?php

use App\Models\Tenants\SecureInitialPrice;
use App\Models\Tenants\Setting;
use App\Models\Tenants\User;
use Laravel\Sanctum\Sanctum;
use Tests\RefreshDatabaseWithTenant;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Setting::set('secure_initial_price_enabled', true);
    $this->user = User::firstOrFail();
    $this->user->update(['password' => bcrypt('password')]);
    Sanctum::actingAs($this->user);
    $this->verify = fn (string $password) => $this->postJson('/api/setting/secure-initial-price/verify', [
        'password' => $password,
    ]);
    $this->change = fn (string $oldPassword) => $this->postJson('/api/setting/secure-initial-price', [
        'old_password' => $oldPassword,
        'password' => 'new-secret',
        'password_confirmation' => 'new-secret',
    ]);
});

test('the API refuses the right password after five wrong ones, for fifteen minutes', function () {
    foreach (range(1, 5) as $attempt) {
        ($this->verify)('wrong')->assertForbidden();
    }

    expect(($this->verify)('password')->assertForbidden()->json('message'))->toContain('15');

    $this->travel(16)->minutes();
    ($this->verify)('password')->assertOk();
});

test('changing the secure password shares the limit', function () {
    SecureInitialPrice::create([
        'user_id' => $this->user->id,
        'password' => bcrypt('secret'),
    ]);

    foreach (range(1, 3) as $attempt) {
        ($this->verify)('wrong')->assertForbidden();
    }
    foreach (range(1, 2) as $attempt) {
        ($this->change)('wrong')->assertForbidden();
    }

    ($this->change)('secret')->assertForbidden();
    ($this->verify)('secret')->assertForbidden();

    $this->travel(16)->minutes();
    ($this->change)('secret')->assertOk();
    ($this->verify)('new-secret')->assertOk();
});

test('a right password starts the count again', function () {
    foreach (range(1, 2) as $round) {
        foreach (range(1, 4) as $attempt) {
            ($this->verify)('wrong')->assertForbidden();
        }
        ($this->verify)('password')->assertOk();
    }
});
