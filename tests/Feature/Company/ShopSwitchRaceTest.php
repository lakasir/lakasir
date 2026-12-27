<?php

use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Tests\RefreshDatabaseWithTenant;

uses(RefreshDatabaseWithTenant::class);

function switchInAnotherRequest(int $companyId): void
{
    $other = clone session()->driver();
    $other->put('company_id', $companyId);
    $other->save();
}

function storedCompany(): ?int
{
    $stored = clone session()->driver();
    $stored->start();

    return $stored->get('company_id');
}

test('a request that was running during a shop switch keeps the new shop', function () {
    Route::middleware(StartSession::class)->get('/_race', function () {
        session()->put('company_id', 1);
        session()->put('other', 'kept');
        switchInAnotherRequest(2);

        return 'ok';
    });

    $this->withSession(['company_id' => 1])->get('/_race')->assertOk();

    expect(storedCompany())->toBe(2)
        ->and(session('other'))->toBe('kept');
});

test('the request that switches the shop wins', function () {
    Route::middleware(StartSession::class)->get('/_race', function () {
        switchInAnotherRequest(2);
        session()->put('company_id', 3);

        return 'ok';
    });

    $this->withSession(['company_id' => 1])->get('/_race')->assertOk();

    expect(storedCompany())->toBe(3);
});

test('a session that is cleared does not get its shop back', function () {
    Route::middleware(StartSession::class)->get('/_race', function () {
        session()->invalidate();

        return 'ok';
    });

    $this->withSession(['company_id' => 1])->get('/_race')->assertOk();

    expect(storedCompany())->toBeNull();
});
