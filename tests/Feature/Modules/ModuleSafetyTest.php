<?php

use App\Models\Company;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Lakasir\LakasirModule\Filament\Pages\Modules;
use Lakasir\LakasirModule\Models\Plugin;
use Lakasir\LakasirModule\Plugins\PluginInstaller;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

function probePlugin(): Plugin
{
    return Plugin::create([
        'name' => 'lakasir/zz-purge-probe',
        'folder_name' => 'ZzPurgeProbe',
        'version' => '1.0.0',
        'source' => Plugin::SOURCE_UPLOAD,
        'checksum' => str_repeat('a', 64),
    ]);
}

test('purging a module deletes only the current shop its rows', function () {
    $shop = Company::firstOrFail();
    $otherShop = Company::create(['name' => 'Other Shop']);

    $shop->makeCurrent();

    Schema::dropIfExists('zz_purge_probe');

    Schema::create('zz_purge_probe', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('company_id');
    });

    $plugin = probePlugin();

    foreach ([$shop->id, $otherShop->id] as $companyId) {
        $plugin->companyPlugins()->create(['company_id' => $companyId]);

        Schema::getConnection()->table('zz_purge_probe')->insert(['company_id' => $companyId]);
    }

    app(PluginInstaller::class)->purge($plugin, ['zz_purge_probe'], $shop->id);

    expect(Schema::hasTable('zz_purge_probe'))->toBeTrue()
        ->and(Schema::getConnection()->table('zz_purge_probe')->pluck('company_id')->all())->toBe([$otherShop->id])
        ->and($plugin->companyPlugins()->pluck('company_id')->all())->toBe([$otherShop->id])
        ->and(Plugin::query()->whereKey($plugin->getKey())->exists())->toBeTrue();
});

test('a module cannot be removed while another shop has it enabled', function () {
    $shop = Company::firstOrFail();
    $otherShop = Company::create(['name' => 'Other Shop']);

    $shop->makeCurrent();

    $plugin = probePlugin();

    $plugin->companyPlugins()->create(['company_id' => $otherShop->id, 'state' => 'enabled']);

    expect(fn () => app(PluginInstaller::class)->uninstall($plugin, $shop->id))
        ->toThrow(RuntimeException::class);

    expect($plugin->fresh()->removed_at)->toBeNull();
});

test('module routes require authentication', function () {
    $route = collect(Route::getRoutes())
        ->first(fn ($route) => str_starts_with($route->uri(), 'modules/warehouse'));

    expect($route)->not->toBeNull()
        ->and($route->gatherMiddleware())->toContain('auth');

    $this->get('/modules/warehouse')->assertRedirect();
})->skip(fn () => ! is_dir(base_path('modules/Warehouse')), 'The Warehouse module is not checked out.');

test('the modules page needs the manage module permission', function () {
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    actingAs(User::firstOrFail());

    expect(Modules::canAccess())->toBeTrue();

    $cashier = shopRole('kasir', ['read product']);

    actingAs($cashier);

    expect(Modules::canAccess())->toBeFalse();

    $this->get('/member/modules-overview')->assertForbidden();
});

test('a role that was granted the manage module permission reaches the modules page', function () {
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    actingAs(shopRole('supervisor', ['manage module']));

    expect(Modules::canAccess())->toBeTrue();
});

test('the modules page renders for the owner', function () {
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    actingAs(User::firstOrFail());

    $this->get('/member/modules-overview')
        ->assertOk()
        ->assertSee(__('Modules'));
});

function shopRole(string $role, array $permissions): User
{
    $user = User::create([
        'name' => $role,
        'email' => $role.'@toko.test',
        'password' => bcrypt('password'),
    ]);

    $user->companies()->syncWithoutDetaching([Company::currentId() => ['is_owner' => false]]);

    $model = Role::firstOrCreate([
        'name' => $role,
        'company_id' => Company::currentId(),
        'guard_name' => 'web',
    ]);

    foreach ($permissions as $name) {
        $model->permissions()->syncWithoutDetaching(
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']),
        );
    }

    $user->assignRole($model);

    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}
