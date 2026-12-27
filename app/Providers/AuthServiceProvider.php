<?php

namespace App\Providers;

use App\Models\Company;
use App\Models\Tenants\Category;
use App\Models\Tenants\Member;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\PriceUnit;
use App\Models\Tenants\Product;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Receivable;
use App\Models\Tenants\ReceivablePayment;
use App\Models\Tenants\Selling;
use App\Models\Tenants\StockOpname;
use App\Models\Tenants\Supplier;
use App\Models\Tenants\Table;
use App\Models\Tenants\User;
use App\Models\Tenants\Voucher;
use App\Policies\Tenants\CategoryPolicy;
use App\Policies\Tenants\CompanyPolicy;
use App\Policies\Tenants\MemberPolicy;
use App\Policies\Tenants\PaymentMethodPolicy;
use App\Policies\Tenants\PermissionPolicy;
use App\Policies\Tenants\PriceUnitPolicy;
use App\Policies\Tenants\ProductPolicy;
use App\Policies\Tenants\PurchasingPolicy;
use App\Policies\Tenants\ReceivablePaymentPolicy;
use App\Policies\Tenants\ReceivablePolicy;
use App\Policies\Tenants\RolePolicy;
use App\Policies\Tenants\SellingPolicy;
use App\Policies\Tenants\StockOpnamePolicy;
use App\Policies\Tenants\SupplierPolicy;
use App\Policies\Tenants\TablePolicy;
use App\Policies\Tenants\UserPolicy;
use App\Policies\Tenants\VoucherPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AuthServiceProvider extends ServiceProvider
{
    protected $policies = [
        Company::class => CompanyPolicy::class,
        Member::class => MemberPolicy::class,
        PriceUnit::class => PriceUnitPolicy::class,
        Product::class => ProductPolicy::class,
        Category::class => CategoryPolicy::class,
        Supplier::class => SupplierPolicy::class,
        PaymentMethod::class => PaymentMethodPolicy::class,
        User::class => UserPolicy::class,
        Role::class => RolePolicy::class,
        Permission::class => PermissionPolicy::class,
        Selling::class => SellingPolicy::class,
        Purchasing::class => PurchasingPolicy::class,
        StockOpname::class => StockOpnamePolicy::class,
        Receivable::class => ReceivablePolicy::class,
        ReceivablePayment::class => ReceivablePaymentPolicy::class,
        Voucher::class => VoucherPolicy::class,
        Table::class => TablePolicy::class,
    ];

    public function register() {}

    public function boot()
    {
        $this->registerPolicies();

        // Only fills in an answer when no policy answered: a policy's explicit
        // false must stand, so an owner still cannot edit a co-owner.
        Gate::after(function (User $user, string $ability) {
            if ($user->isOwner()) {
                return true;
            }

            // checkPermissionTo reads every role, not just the first one.
            return $user->checkPermissionTo($ability) ?: null;
        });
    }
}
