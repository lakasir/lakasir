<?php

use App\Models\Company;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Lakasir\LakasirModule\Filament\Pages\Modules;
use Lakasir\LakasirModule\Models\CompanyPlugin;
use Lakasir\LakasirModule\Models\ModuleModel;
use Lakasir\LakasirModule\Models\Plugin;
use Lakasir\LakasirModule\Plugins\MigrationLedger;
use Lakasir\LakasirModule\Plugins\ModuleEnablement;
use Lakasir\LakasirModule\Plugins\PluginInstaller;
use Lakasir\LakasirModule\Plugins\PluginManifest;
use Livewire\Livewire;
use Modules\Warehouse\Models\RawMaterial;
use Modules\Warehouse\Models\Unit;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

class ZzModuleModelProbe extends ModuleModel
{
    protected $table = 'zz_module_model_probe';

    protected $guarded = ['id'];

    public $timestamps = false;
}

test('a module model is filled with and filtered by the current company', function () {
    Schema::create('zz_module_model_probe', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('company_id')->nullable();
        $table->string('name');
    });

    try {
        $shop = Company::firstOrFail();
        $otherShop = Company::create(['name' => 'Other Shop']);

        $mine = ZzModuleModelProbe::create(['name' => 'mine']);

        $otherShop->makeCurrent();
        ZzModuleModelProbe::create(['name' => 'theirs']);

        $shop->makeCurrent();

        expect($mine->company_id)->toBe($shop->id)
            ->and(ZzModuleModelProbe::pluck('name')->all())->toBe(['mine'])
            ->and(DB::table('zz_module_model_probe')->count())->toBe(2);

        Company::forgetCurrent();

        expect(ZzModuleModelProbe::count())->toBe(0);
    } finally {
        Schema::drop('zz_module_model_probe');
    }
});

test('the modules page enables and disables a module for the current shop only', function () {
    $folder = 'ZzPageProbe';
    File::ensureDirectoryExists(base_path("modules/{$folder}"));

    try {
        Filament::setCurrentPanel(Filament::getPanel('tenant'));
        actingAs(User::firstOrFail());

        $otherShop = Company::create(['name' => 'Other Shop']);

        Livewire::test(Modules::class)->call('enableModule', $folder);

        $plugin = Plugin::query()->where('folder_name', $folder)->firstOrFail();

        expect($plugin->stateFor(Company::currentId()))->toBe(CompanyPlugin::STATE_ENABLED)
            ->and($plugin->stateFor($otherShop->id))->toBe(CompanyPlugin::STATE_PENDING)
            ->and(collect((new Modules)->getModules())->firstWhere('name', $folder)['state'])->toBe(CompanyPlugin::STATE_ENABLED);

        Livewire::test(Modules::class)->call('disableModule', $folder);

        expect($plugin->stateFor(Company::currentId()))->toBe(CompanyPlugin::STATE_DISABLED);
    } finally {
        File::deleteDirectory(base_path("modules/{$folder}"));
    }
});

test('the warehouse migrations scope every owned table by company and leave units global', function () {
    $plugin = moduleUnderTest('Warehouse', 'lakasir/warehouse');
    $before = array_column(Schema::getTables(), 'name');

    try {
        app(PluginInstaller::class)->migrate($plugin);

        $manifest = PluginManifest::fromFile(base_path('modules/Warehouse/lakasir.json'));

        foreach ($manifest->ownedTables() as $table) {
            expect(Schema::hasColumn($table, 'company_id'))->toBeTrue("{$table} has no company_id");
        }

        expect($manifest->globalTables())->toBe(['units'])
            ->and(Schema::hasColumn('units', 'company_id'))->toBeFalse()
            ->and($plugin->fresh()->isMigrated())->toBeTrue()
            ->and(is_subclass_of(RawMaterial::class, ModuleModel::class))->toBeTrue()
            ->and(is_subclass_of(Unit::class, ModuleModel::class))->toBeFalse();

        DB::table('raw_materials')->insert(['name' => 'Ayam', 'sku' => 'AYM', 'quantity' => 1, 'unit' => 'kg', 'price_per_unit' => 37000, 'company_id' => null]);

        app(ModuleEnablement::class)->enable($plugin, Company::currentId());

        expect(DB::table('raw_materials')->where('name', 'Ayam')->value('company_id'))->toBe(Company::currentId());

        expect(fn () => Unit::query()->firstOrFail()->update(['factor' => 2]))
            ->toThrow(LogicException::class, 'read-only');
    } finally {
        dropModuleTables($plugin, $before);
    }
})->skip(fn () => ! is_file(base_path('modules/Warehouse/lakasir.json')), 'The Warehouse module is not checked out.');

/**
 * The application ships the module's receivable migrations under the same
 * names, so this runs against a ledger that already exists, the way an
 * installation that has used the module does: `adopt()` then takes over the
 * application's records and only the module's own migrations run.
 */
test('the debts and receivables migrations scope the debts table by company', function () {
    $link = base_path('modules/DebtsAndReceivables');
    symlink(realpath(base_path('../../debts-and-receivables')), $link);

    $plugin = moduleUnderTest('DebtsAndReceivables', 'lakasir/debtsandreceivables');
    $before = array_column(Schema::getTables(), 'name');

    try {
        $empty = storage_path('app/testing-empty-migrations');
        File::ensureDirectoryExists($empty);
        MigrationLedger::run(MigrationLedger::nameFor($plugin->name), $empty);
        File::deleteDirectory($empty);

        app(PluginInstaller::class)->migrate($plugin);

        $manifest = PluginManifest::fromFile($link.'/lakasir.json');

        expect($manifest->ownedTables())->toBe(['debts'])
            ->and($manifest->folder())->toBe('DebtsAndReceivables')
            ->and(Schema::hasColumn('debts', 'company_id'))->toBeTrue()
            ->and(Schema::hasColumn('receivables', 'company_id'))->toBeTrue();
    } finally {
        dropModuleTables($plugin, $before);
        unlink($link);
    }
})->skip(fn () => ! is_file(base_path('../../debts-and-receivables/lakasir.json')) || file_exists(base_path('modules/DebtsAndReceivables')), 'The Debts and Receivables module is not checked out next to the app.');

function moduleUnderTest(string $folder, string $package): Plugin
{
    $manifest = PluginManifest::fromFile(base_path("modules/{$folder}/lakasir.json"));

    return Plugin::create([
        'slug' => $manifest->slug,
        'name' => $package,
        'folder_name' => $folder,
        'version' => $manifest->version,
        'source' => Plugin::SOURCE_LOCAL,
        'manifest' => $manifest->toArray(),
    ]);
}

/**
 * Module migrations are not reliably reversible (Warehouse's own `down()`
 * cannot drop an index a foreign key needs), so the tables a test created are
 * dropped directly.
 *
 * @param  array<int, string>  $before
 */
function dropModuleTables(Plugin $plugin, array $before): void
{
    $created = array_diff(array_column(Schema::getTables(), 'name'), $before);
    $created[] = MigrationLedger::nameFor($plugin->name);

    Schema::disableForeignKeyConstraints();

    foreach ($created as $table) {
        Schema::dropIfExists($table);
    }

    Schema::enableForeignKeyConstraints();
}
