<?php

use App\Filament\Tenant\Pages\TenantLogin;
use App\Models\Tenants\Profile;
use App\Models\Tenants\User;
use App\Services\Tenants\ProductReportService;
use App\Services\VoucherService;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

afterEach(fn () => Carbon::setTestNow());

test('a user without a timezone gets the Jakarta day', function (?string $timezone, bool $hasProfile) {
    Carbon::setTestNow('2026-12-25 20:00:00');
    $user = User::firstOrFail();
    if ($hasProfile) {
        $user->profile()->create(['timezone' => $timezone]);
    }
    actingAs($user);

    expect(Profile::currentTimezone())->toBe('Asia/Jakarta')
        ->and(VoucherService::today())->toBe('2026-12-26')
        ->and((new ProductReportService)->generate([])['header']['start_date'])->toBe('26 December 2026');
})->with([
    'no profile' => [null, false],
    'null' => [null, true],
    'empty' => ['', true],
]);

test('a chosen timezone is kept, also by signing in', function (?string $chosen, string $expected) {
    $user = User::firstOrFail();
    $user->update(['password' => bcrypt('password')]);
    $user->profile()->create(['timezone' => $chosen]);
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    Livewire::test(TenantLogin::class)
        ->fillForm([
            'email' => $user->email,
            'password' => 'password',
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    expect($user->profile()->sole()->timezone)->toBe($expected);
})->with([
    'chosen' => ['Asia/Makassar', 'Asia/Makassar'],
    'missing' => [null, 'Asia/Jakarta'],
]);
