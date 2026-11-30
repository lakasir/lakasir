<?php

use App\Filament\Tenant\Widgets\GettingStarted;
use App\Livewire\OnboardingTour;
use App\Models\Company;
use App\Models\Tenants\Category;
use App\Models\Tenants\Product;
use App\Models\Tenants\Selling;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

function cashierUser(array $permissions): User
{
    $role = Role::firstOrCreate([
        'name' => 'kasir',
        'company_id' => Company::currentId(),
        'guard_name' => 'web',
    ]);

    foreach ($permissions as $name) {
        $role->permissions()->syncWithoutDetaching(
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']),
        );
    }

    $user = User::create([
        'name' => 'Kasir',
        'email' => 'kasir@toko.test',
        'password' => bcrypt('password'),
    ]);

    $user->companies()->syncWithoutDetaching([Company::currentId() => ['is_owner' => false]]);
    $user->assignRole($role);

    return $user->fresh();
}

function signIn(User $user): void
{
    actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
}

test('a cashier only gets the steps their permissions allow', function () {
    signIn(cashierUser(['create selling']));

    $labels = array_column(GettingStarted::steps(), 'label');

    expect($labels)->toBe([__('Ring up your first sale')]);
});

test('the checklist hides once dismissed', function () {
    $user = User::first();
    signIn($user);

    expect(GettingStarted::steps())->not->toBeEmpty();

    Livewire::test(GettingStarted::class)->call('dismiss');

    expect($user->fresh()->onboarding_dismissed_at)->not->toBeNull()
        ->and(GettingStarted::steps())->toBeEmpty()
        ->and(GettingStarted::canView())->toBeFalse();
});

test('the tour walks the dashboard once and then stays finished', function () {
    $user = User::first();
    signIn($user);

    $this->get('/member')->assertOk()->assertSee(__('Skip the tour'));

    Livewire::test(OnboardingTour::class)->call('finish');

    expect($user->fresh()->onboarding_tour_finished_at)->not->toBeNull();

    $this->get('/member')->assertOk()->assertDontSee(__('Skip the tour'));
});

test("another user's sale does not complete mine", function () {
    $owner = User::first();
    $category = Category::firstOrCreate(['name' => 'UMUM']);

    Product::create([
        'name' => 'Kopi',
        'category_id' => $category->id,
        'initial_price' => 1000,
        'selling_price' => 2000,
        'stock' => 5,
    ]);
    Selling::create([
        'user_id' => $owner->id,
        'total_price' => 2000,
        'payed_money' => 2000,
        'money_changes' => 0,
        'total_qty' => 1,
    ]);

    signIn(cashierUser(['create selling']));

    expect(array_column(GettingStarted::steps(), 'label'))->toBe([__('Ring up your first sale')]);
});
