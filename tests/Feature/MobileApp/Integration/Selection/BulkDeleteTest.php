<?php

use App\Features\Member as MemberFeature;
use App\Features\PaymentMethod as PaymentMethodFeature;
use App\Features\Permission as PermissionFeature;
use App\Features\Role as RoleFeature;
use App\Features\Supplier as SupplierFeature;
use App\Features\User as UserFeature;
use App\Features\Voucher as VoucherFeature;
use App\Livewire\App\Members\Index as MemberIndex;
use App\Livewire\App\PaymentMethods\Index as PaymentMethodIndex;
use App\Livewire\App\Roles\Index as RoleIndex;
use App\Livewire\App\Suppliers\Index as SupplierIndex;
use App\Livewire\App\Users\Index as UserIndex;
use App\Livewire\App\Vouchers\Index as VoucherIndex;
use App\Models\Tenants\Member;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Role;
use App\Models\Tenants\Supplier;
use App\Models\Tenants\User;
use App\Models\Tenants\Voucher;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    foreach ([
        MemberFeature::class,
        PaymentMethodFeature::class,
        PermissionFeature::class,
        RoleFeature::class,
        SupplierFeature::class,
        UserFeature::class,
        VoucherFeature::class,
    ] as $feature) {
        Feature::activate($feature);
    }
});

test('roles are bulk deleted', function () {
    actingAs(selectionLaneOwner());
    $a = Role::create([
        'name' => 'sel-a',
        'guard_name' => 'web',
    ]);
    $b = Role::create([
        'name' => 'sel-b',
        'guard_name' => 'web',
    ]);

    Livewire::test(RoleIndex::class)
        ->call('toggleSelecting')
        ->call('toggleSelected', $a->id)
        ->call('toggleSelected', $b->id)
        ->call('confirmDeleteSelected')
        ->assertDispatched('app-confirm')
        ->call('deleteSelected')
        ->assertDispatched('app-toast', type: 'success')
        ->assertSet('selecting', false)
        ->assertSet('selected', []);

    expect(Role::whereKey([
        $a->id,
        $b->id,
    ])->count())->toBe(0);
});

test('suppliers are bulk deleted', function () {
    actingAs(selectionLaneOwner());
    $a = Supplier::create(['name' => 'Sel Supplier A']);
    $b = Supplier::create(['name' => 'Sel Supplier B']);

    Livewire::test(SupplierIndex::class)
        ->call('toggleSelecting')
        ->call('toggleSelected', $a->id)
        ->call('toggleSelected', $b->id)
        ->call('deleteSelected')
        ->assertDispatched('app-toast', type: 'success');

    expect(Supplier::whereKey([
        $a->id,
        $b->id,
    ])->count())->toBe(0)
        ->and(Supplier::onlyTrashed()->whereKey([
            $a->id,
            $b->id,
        ])->count())->toBe(2);
});

test('payment methods are bulk deleted and the selection is hidden for only trashed', function () {
    actingAs(selectionLaneOwner());
    $a = PaymentMethod::create([
        'name' => 'Sel Transfer A',
        'is_cash' => false,
    ]);
    $b = PaymentMethod::create([
        'name' => 'Sel Transfer B',
        'is_cash' => false,
    ]);

    Livewire::test(PaymentMethodIndex::class)
        ->call('toggleSelecting')
        ->call('toggleSelected', $a->id)
        ->call('toggleSelected', $b->id)
        ->call('deleteSelected')
        ->assertDispatched('app-toast', type: 'success')
        ->set('filters.trashed', 'only')
        ->assertDontSeeHtml('data-test="payment-methods-select"')
        ->call('toggleSelecting')
        ->assertSet('selecting', false);

    expect(PaymentMethod::onlyTrashed()->whereKey([
        $a->id,
        $b->id,
    ])->count())->toBe(2);
});

test('vouchers are bulk deleted from the selection UI', function () {
    actingAs(selectionLaneOwner());
    $a = Voucher::factory()->create([
        'name' => 'Sel Voucher A',
        'code' => 'SELA',
    ]);
    $b = Voucher::factory()->create([
        'name' => 'Sel Voucher B',
        'code' => 'SELB',
    ]);

    Livewire::test(VoucherIndex::class)
        ->assertSeeHtml('data-test="vouchers-select"')
        ->assertDontSeeHtml('data-test="selection-bar"')
        ->call('toggleSelecting')
        ->assertSeeHtml('data-test="list-item-checkbox"')
        ->assertSeeHtml('data-test="selection-bar"')
        ->assertSeeHtml('role="checkbox"')
        ->call('toggleSelected', $a->id)
        ->assertSeeHtml('aria-checked="true"')
        ->call('toggleSelected', $b->id)
        ->call('deleteSelected');

    expect(Voucher::whereKey([
        $a->id,
        $b->id,
    ])->count())->toBe(0);
});

test('a member still used by a sale is skipped by bulk delete with a red toast', function () {
    actingAs(selectionLaneOwner());
    $free = Member::create([
        'name' => 'Sel Free',
        'code' => 'M-FREE',
    ]);
    $used = selectionLaneMemberInUse('Sel Used');

    Livewire::test(MemberIndex::class)
        ->call('toggleSelecting')
        ->call('toggleSelected', $free->id)
        ->call('toggleSelected', $used->id)
        ->call('deleteSelected')
        ->assertDispatched('app-toast', type: 'danger');

    expect(Member::find($free->id))->toBeNull()
        ->and(Member::find($used->id))->not->toBeNull();
});

test('deleting a referenced member shows the friendly FK message', function () {
    actingAs(selectionLaneOwner());
    $used = selectionLaneMemberInUse('Sel Referenced');

    Livewire::test(MemberIndex::class)
        ->call('deleteRecord', $used->id)
        ->assertDispatched('app-toast', message: 'This record is still used elsewhere and cannot be deleted.', type: 'danger');

    expect(Member::find($used->id))->not->toBeNull();
});

test('users are bulk deleted by the owner', function () {
    actingAs(selectionLaneOwner());
    $a = selectionLaneStaff('sel-a@toko.test');
    $b = selectionLaneStaff('sel-b@toko.test');

    Livewire::test(UserIndex::class)
        ->call('toggleSelecting')
        ->call('toggleSelected', $a->id)
        ->call('toggleSelected', $b->id)
        ->call('deleteSelected')
        ->assertDispatched('app-toast', type: 'success');

    expect(User::whereKey([
        $a->id,
        $b->id,
    ])->count())->toBe(0);
});

test('bulk delete skips the owner for a staff member allowed to delete users', function () {
    $other = selectionLaneStaff('sel-other@toko.test');
    $owner = selectionLaneOwner();
    actingAs(selectionLaneStaff('sel-admin@toko.test', [
        'read user',
        'delete user',
    ]));

    Livewire::test(UserIndex::class)
        ->call('toggleSelecting')
        ->call('toggleSelected', $owner->id)
        ->call('toggleSelected', $other->id)
        ->call('deleteSelected')
        ->assertDispatched('app-toast', type: 'danger');

    expect(User::find($owner->id))->not->toBeNull()
        ->and(User::find($other->id))->toBeNull();
});

test('selection mode is not offered without the delete permission', function () {
    actingAs(selectionLaneStaff('sel-reader@toko.test', ['read voucher']));
    Voucher::factory()->create([
        'name' => 'Sel Voucher',
        'code' => 'SELR',
    ]);

    Livewire::test(VoucherIndex::class)
        ->assertSee('Sel Voucher')
        ->assertDontSeeHtml('data-test="vouchers-select"')
        ->call('toggleSelected', Voucher::firstOrFail()->id)
        ->call('deleteSelected')
        ->assertDispatched('app-toast', type: 'danger');

    expect(Voucher::count())->toBe(1);
});
