<?php

use App\Models\Tenants\Member;
use Tests\RefreshDatabaseWithTenant;

uses(RefreshDatabaseWithTenant::class);

test('the generated customer code skips a code typed by hand', function () {
    Member::create(['name' => 'Manual', 'code' => '1']);
    Member::create(['name' => 'Short', 'code' => 'AB']);

    $generated = Member::create(['name' => 'Generated']);

    expect($generated->code)->toBe('CUS0001')
        ->and(Member::count())->toBe(3);
});

test('the generated customer code continues past the highest generated one', function () {
    expect(Member::create(['name' => 'First'])->code)->toBe('CUS0001');

    Member::create(['name' => 'Handwritten', 'code' => 'ZZZZ']);
    Member::create(['name' => 'Second', 'code' => 'CUS0002']);

    expect(Member::create(['name' => 'Third'])->code)->toBe('CUS0003');
});

test('each company numbers its own customers', function () {
    mockTenant('toko_satu');
    expect(Member::create(['name' => 'A'])->code)->toBe('CUS0001')
        ->and(Member::create(['name' => 'B'])->code)->toBe('CUS0002');

    mockTenant('toko_dua');
    expect(Member::count())->toBe(0)
        ->and(Member::create(['name' => 'C'])->code)->toBe('CUS0001');
});

test('a custom code that starts with or contains CUS does not block the next code', function () {
    Member::create(['name' => 'Generated']);
    foreach (['CUSTOM1', 'VIPCUS99999', 'CUS00001A', 'CUS00001'] as $code) {
        Member::create([
            'name' => 'Custom',
            'code' => $code,
        ]);
    }
    Member::create([
        'name' => 'Handwritten',
        'code' => 'CUS0500',
    ]);

    expect(Member::create(['name' => 'Next'])->code)->toBe('CUS0501')
        ->and(Member::create(['name' => 'After'])->code)->toBe('CUS0502');
});
