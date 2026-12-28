<?php

use App\Enums\SalesChannel;
use App\Features\Discount;
use App\Features\SellingTax;
use App\Models\Company;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Role;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Models\Tenants\User;
use App\Services\Tenants\ChannelFeeSettings;
use App\Services\Tenants\DashboardService;
use App\Services\Tenants\SellingService;
use Laravel\Pennant\Feature;
use Spatie\Permission\Models\Permission;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

require_once __DIR__.'/Livewire/Pos/helpers.php';

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    posActingAs();
    $this->product = posProduct();
});

function friendCashier(array $permissions): User
{
    $user = User::factory()->create();
    $user->companies()->attach(Company::currentId(), ['is_owner' => false]);
    $user->givePermissionTo($permissions);

    return $user->fresh();
}

/**
 * @return array<string, mixed>
 */
function friendInput(float $total, array $input = []): array
{
    return array_merge([
        'friend_price' => true,
        'total_price' => $total,
        'note' => 'teman',
        'payment_method_id' => PaymentMethod::firstOrFail()->id,
        'payed_money' => 100000,
        'products' => [
            [
                'product_id' => test()->product->id,
                'qty' => 1,
            ],
        ],
    ], $input);
}

function taxOn(float $rate): void
{
    Feature::activate(SellingTax::class);
    Setting::set('default_tax', $rate);
}

test('below the cost a friend price needs its own permission', function () {
    $permissions = [
        'create selling',
        'use friend price',
    ];
    actingAs(friendCashier($permissions));

    postJson('/api/transaction/selling', friendInput(10000))->assertOk();
    $refusal = postJson('/api/transaction/selling', friendInput(9999))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['total_price' => 'You are not allowed to charge this custom total.']);

    expect(strtolower($refusal->getContent()))->not->toContain('cost')->not->toContain('10000')
        ->and(Selling::count())->toBe(1);

    actingAs(friendCashier([
        ...$permissions,
        'use friend price below cost',
    ]));
    postJson('/api/transaction/selling', friendInput(9999))->assertOk();

    expect(Selling::latest('id')->first()->grand_total_price)->toEqual(9999);
});

test('the panel cashier follows the same rule', function () {
    posActingAs(friendCashier([
        'create selling',
        'use friend price',
    ]));
    $page = posPage()->call('addProduct', $this->product->id)->call('applyCustomTotal', 5000, 'teman');

    expect($page->instance()->orderIssues())->toBe(['custom_total' => 'You are not allowed to charge this custom total.']);

    auth()->user()->givePermissionTo('use friend price below cost');
    auth()->user()->unsetRelation('permissions');

    expect($page->instance()->orderIssues())->toBe([]);
});

test('the tax inside a friend price does not count as covering the cost', function () {
    taxOn(10);
    actingAs(friendCashier([
        'create selling',
        'use friend price',
    ]));

    postJson('/api/transaction/selling', friendInput(10999))->assertJsonValidationErrors('total_price');
    postJson('/api/transaction/selling', friendInput(11000))->assertOk();
});

test('a friend price includes the tax', function () {
    taxOn(11);
    Feature::activate(Discount::class);

    postJson('/api/transaction/selling', friendInput(16650, [
        'products' => [
            [
                'product_id' => $this->product->id,
                'qty' => 1,
                'discount_price' => 1000,
            ],
        ],
    ]))->assertOk();

    $selling = Selling::sole();
    expect($selling->grand_total_price)->toEqual(16650)
        ->and($selling->tax_price)->toEqual(1650)
        ->and($selling->total_price)->toEqual(21650)
        ->and($selling->discount_price)->toEqual(4000)
        ->and($selling->money_changes)->toEqual(83350)
        ->and(app(DashboardService::class)->revenue(now()->startOfDay(), now()->addDay()))->toEqual(15000);
});

test('the platform fee follows the amount that is charged', function () {
    taxOn(10);
    Setting::set(ChannelFeeSettings::percentKey(SalesChannel::GoFood), 20);
    Setting::set(ChannelFeeSettings::fixedKey(SalesChannel::GoFood), 1000);
    $service = app(SellingService::class);
    $input = friendInput(11000, ['channel' => 'gofood']);

    expect($service->calculate($input)['fee'])->toEqual(3200)
        ->and($service->calculate([
            ...$input,
            'friend_price' => false,
        ])['fee'])->toEqual(5400);
});

test('the cart keeps the order discount apart from the friend price', function () {
    taxOn(10);
    Feature::activate(Discount::class);
    $page = posPage()
        ->call('addProduct', $this->product->id)
        ->call('applyOrderDiscount', 2000)
        ->call('applyCustomTotal', 13200, 'teman');

    expect($page->instance()->totals)->order_discount->toEqual(2000)->discount_price->toEqual(8000)->tax_price->toEqual(1200);
    expect($page->html())->toMatch('/data-test="pos-summary-discount">-IDR\s*2,000/u');
});

test('the migration gives the permission to admins and leaves custom roles alone', function () {
    $migration = require database_path('migrations/2026_12_27_000001_grant_friend_price_below_cost_permission_to_admins.php');
    $name = 'use friend price below cost';
    $shop = Company::getCurrent();
    $custom = Role::create([
        'name' => 'kasir',
        'guard_name' => 'web',
    ]);
    $extra = Permission::create([
        'name' => 'shop made permission',
        'guard_name' => 'web',
    ]);
    $custom->permissions()->sync([
        $extra->id,
        Permission::where('name', 'use friend price')->where('guard_name', 'web')->sole()->id,
    ]);
    $admin = Role::where('name', 'admin')->sole();
    $admin->permissions()->attach($extra);
    $removed = Permission::where('name', 'delete selling')->where('guard_name', 'web')->sole();
    $admin->permissions()->detach($removed);
    $other = Company::create(['name' => 'Toko B']);
    $other->makeCurrent();
    $otherAdmin = Role::create([
        'name' => 'admin',
        'guard_name' => 'web',
    ]);
    $shop->makeCurrent();

    $migration->down();
    $before = fn (Role $role): array => $role->permissions()->orderBy('permissions.id')->pluck('name')->all();
    $customBefore = $before($custom);
    $adminBefore = $before($admin);
    expect(Permission::where('name', $name)->count())->toBe(0);

    $migration->up();
    $migration->up();

    expect(Permission::where('name', $name)->pluck('guard_name')->sort()->values()->all())->toBe([
        'sanctum',
        'web',
    ])
        ->and($before($custom))->toBe($customBefore)
        ->and($before($admin))->toBe([
            ...$adminBefore,
            $name,
            $name,
        ])
        ->and($otherAdmin->permissions()->pluck('name')->all())->toBe([
            $name,
            $name,
        ])
        ->and($admin->permissions()->whereKey($removed->id)->exists())->toBeFalse();
});

test('the cost of a friend price is the cost of the batches sold', function () {
    Setting::set('selling_method', 'fifo');
    $this->product->stocks()->update(['initial_price' => 15000]);
    actingAs(friendCashier([
        'create selling',
        'use friend price',
    ]));

    postJson('/api/transaction/selling', friendInput(14999))->assertJsonValidationErrors('total_price');
    postJson('/api/transaction/selling', friendInput(15000))->assertOk();

    expect((float) Selling::sole()->total_cost)->toBe(15000.0);
});
