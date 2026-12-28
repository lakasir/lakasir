<?php

use App\Features\Voucher as VoucherFeature;
use App\Filament\Tenant\Pages\Cashier;
use App\Filament\Tenant\Pages\POS;
use App\Models\Company;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Product;
use App\Models\Tenants\Selling;
use App\Models\Tenants\User;
use App\Models\Tenants\Voucher;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Feature::activate(VoucherFeature::class);
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
});

afterEach(fn () => Carbon::setTestNow());

function voucherDayAt(string $moment, string $timezone): Product
{
    Carbon::setTestNow(Carbon::parse($moment, $timezone)->utc());
    $user = User::firstOrFail();
    Company::getCurrent()->update(['timezone' => $timezone]);
    Voucher::factory()->create([
        'code' => 'DAY',
        'start_date' => '2026-12-20',
        'expired' => '2026-12-26',
    ]);
    $product = Product::factory()->create([
        'initial_price' => 10000,
        'selling_price' => 20000,
        'stock' => 10,
    ]);
    CartItem::factory()->create([
        'user_id' => $user->id,
        'product_id' => $product->id,
        'qty' => 1,
        'price' => 20000,
        'discount_price' => 0,
    ]);
    actingAs($user->fresh());

    return $product;
}

dataset('voucher days', [
    'last local day, already the next day in UTC' => ['2026-12-26 23:30', 'America/New_York', true],
    'day after, still the last day in UTC' => ['2026-12-27 03:00', 'Asia/Jakarta', false],
    'first local day, still the day before in UTC' => ['2026-12-20 03:00', 'Asia/Jakarta', true],
    'day before, already the first day in UTC' => ['2026-12-19 23:30', 'America/New_York', false],
]);

test('the API follows the local day of the shop', function (string $moment, string $timezone, bool $valid) {
    $product = voucherDayAt($moment, $timezone);

    postJson('/api/transaction/voucher/check', [
        'code' => 'DAY',
        'total_price' => 20000,
    ])->assertStatus($valid ? 200 : 422);

    postJson('/api/transaction/selling', [
        'payed_money' => 20000,
        'friend_price' => false,
        'payment_method_id' => PaymentMethod::firstOrFail()->id,
        'voucher' => 'DAY',
        'products' => [
            [
                'product_id' => $product->id,
                'qty' => 1,
            ],
        ],
    ])->assertStatus($valid ? 200 : 422);

    expect(Selling::count())->toBe($valid ? 1 : 0);
})->with('voucher days');

test('the panel cashier and the POS follow the local day of the shop', function (string $moment, string $timezone, bool $valid) {
    voucherDayAt($moment, $timezone);
    $codes = $valid ? ['DAY'] : [];

    expect(Livewire::test(Cashier::class)->instance()->availableVoucher->pluck('code')->all())->toBe($codes);

    $page = Livewire::test(POS::class);
    expect($page->instance()->availableVouchers->pluck('code')->all())->toBe($codes);
    $page->call('applyVoucher', 'DAY')->assertReturned($valid);
})->with('voucher days');
