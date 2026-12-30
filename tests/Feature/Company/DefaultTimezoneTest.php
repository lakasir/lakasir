<?php

use App\Filament\Tenant\Pages\GeneralSetting;
use App\Filament\Tenant\Pages\TenantLogin;
use App\Models\Company;
use App\Models\Tenants\Profile;
use App\Models\Tenants\Selling;
use App\Models\Tenants\User;
use App\Services\ProvisionCompany;
use App\Services\Tenants\ProductReportService;
use App\Services\VoucherService;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\putJson;

uses(RefreshDatabaseWithTenant::class);

afterEach(fn () => Carbon::setTestNow());

function timezoneMigration(): object
{
    return require database_path('migrations/2026_12_27_000000_add_timezone_to_companies_table.php');
}

test('a shop without a timezone has the Jakarta day', function (?string $timezone) {
    Carbon::setTestNow('2026-12-25 20:00:00');
    Company::getCurrent()->update(['timezone' => $timezone]);
    actingAs(User::firstOrFail());

    expect(Profile::currentTimezone())->toBe('Asia/Jakarta')
        ->and(VoucherService::today())->toBe('2026-12-26')
        ->and((new ProductReportService)->generate([])['header']['start_date'])->toBe('26 December 2026');
})->with([
    'null' => null,
    'empty' => '',
]);

test('everyone in a shop has the day of that shop, whatever their profile says', function () {
    Carbon::setTestNow('2026-12-25 16:30:00');
    $shop = Company::getCurrent();
    $shop->update(['timezone' => 'Asia/Makassar']);
    $user = User::firstOrFail();
    $user->profile()->create(['timezone' => 'America/New_York']);
    actingAs($user);

    expect(VoucherService::today())->toBe('2026-12-26');

    Company::create(['name' => 'Toko B', 'timezone' => 'Asia/Jakarta'])->makeCurrent();

    expect(VoucherService::today())->toBe('2026-12-25');
});

test('the dashboard API uses the day of the shop, not the one the client sends', function () {
    Carbon::setTestNow('2026-12-25 20:00:00');
    actingAs(User::firstOrFail());
    Selling::create([
        'date' => '2026-12-25 18:00:00',
        'payed_money' => 0,
        'money_changes' => 0,
        'total_price' => 5000,
        'total_qty' => 1,
    ]);

    getJson('/api/transaction/dashboard/total-sales?timezone=America/New_York&filter_type=yesterday')
        ->assertOk()
        ->assertJsonPath('data.total_sales', 0);
});

test('signing in no longer writes a timezone', function (?string $chosen) {
    $user = User::firstOrFail();
    $user->update(['password' => bcrypt('password')]);
    if ($chosen !== null) {
        $user->profile()->create(['timezone' => $chosen]);
    }
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    Livewire::test(TenantLogin::class)
        ->fillForm([
            'email' => $user->email,
            'password' => 'password',
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    expect($user->profile()->sole()->timezone)->toBe($chosen)
        ->and(Company::getCurrent()->fresh()->timezone)->toBeNull();
})->with([
    'chosen' => 'Asia/Makassar',
    'missing' => null,
]);

test('the shop settings store the timezone of the shop', function () {
    actingAs(User::firstOrFail());
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
    $about = [
        'shop_name' => 'Toko',
        'business_type' => 'retail',
        'shop_location' => 'Makassar',
    ];

    Livewire::test(GeneralSetting::class)
        ->set('about', [
            ...$about,
            'timezone' => 'Mars/Base',
        ])
        ->call('saveAbout')
        ->assertHasErrors('about.timezone')
        ->set('about.timezone', 'Asia/Makassar')
        ->call('saveAbout')
        ->assertHasNoErrors()
        ->assertSet('about.timezone', 'Asia/Makassar');

    expect(Company::getCurrent()->fresh()->timezone)->toBe('Asia/Makassar');

    putJson('/api/about', [
        ...$about,
        'timezone' => 'Asia/Jayapura',
    ])->assertOk();
    getJson('/api/about')->assertJsonPath('data.timezone', 'Asia/Jayapura');
    putJson('/api/about', $about)->assertOk();
    getJson('/api/about')->assertJsonPath('data.timezone', 'Asia/Jayapura');
});

test('a shop opened from another shop starts in the same timezone', function () {
    Company::getCurrent()->update(['timezone' => 'Asia/Makassar']);
    $service = app(ProvisionCompany::class);

    expect($service->create(['name' => 'Cabang'])->timezone)->toBe('Asia/Makassar')
        ->and($service->create([
            'name' => 'Cloud',
            'provisioned_by' => 'cloud',
        ])->timezone)->toBeNull();
});

test('the migration takes the timezone of the owner and moves no date', function () {
    $shop = Company::getCurrent();
    $owner = User::firstOrFail();
    $staff = User::factory()->create();
    $staff->companies()->attach($shop->id, ['is_owner' => false]);
    $staff->profile()->create(['timezone' => 'America/New_York']);
    $owner->profile()->create(['timezone' => 'Asia/Makassar']);
    $chosen = Company::create(['name' => 'Chosen', 'timezone' => 'Asia/Tokyo']);
    $second = Company::create(['name' => 'Second']);
    $owner->companies()->attach([
        $chosen->id => ['is_owner' => true],
        $second->id => ['is_owner' => true],
    ]);
    $ownerless = Company::create(['name' => 'Ownerless']);
    $invalid = Company::create(['name' => 'Invalid']);
    $other = User::factory()->create();
    $other->companies()->attach($invalid->id, ['is_owner' => true]);
    $other->profile()->create(['timezone' => 'WIB']);
    actingAs($owner);
    $sale = Selling::create([
        'date' => '2026-12-25 18:00:00',
        'payed_money' => 0,
        'money_changes' => 0,
        'total_price' => 5000,
        'total_qty' => 1,
    ])->fresh()->getRawOriginal();

    timezoneMigration()->up();
    timezoneMigration()->up();

    expect($shop->fresh()->timezone)->toBe('Asia/Makassar')
        ->and($second->fresh()->timezone)->toBe('Asia/Makassar')
        ->and($chosen->fresh()->timezone)->toBe('Asia/Tokyo')
        ->and($ownerless->fresh()->timezone)->toBeNull()
        ->and($invalid->fresh()->timezone)->toBeNull()
        ->and($staff->profile()->sole()->timezone)->toBe('America/New_York')
        ->and(Selling::sole()->getRawOriginal())->toBe($sale);
});
