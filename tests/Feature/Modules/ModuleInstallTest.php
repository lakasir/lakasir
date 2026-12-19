<?php

use App\Models\Company;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Lakasir\LakasirModule\Models\CompanyPlugin;
use Lakasir\LakasirModule\Models\Plugin;
use Lakasir\LakasirModule\Plugins\MigrationLedger;
use Lakasir\LakasirModule\Plugins\PluginArchiveInspector;
use Lakasir\LakasirModule\Plugins\PluginInstaller;
use Lakasir\LakasirModule\Plugins\TenantBoundaryViolation;
use Lakasir\LakasirModule\Support\ModuleManifests;
use Tests\RefreshDatabaseWithTenant;

uses(RefreshDatabaseWithTenant::class);

const INSTALL_FOLDER = 'ZzTenantProbe';

const INSTALL_PACKAGE = 'lakasir/zz-tenant-probe';

beforeEach(function () {
    config(['lakasir-module.composer_binary' => '/bin/true']);

    $this->root = storage_path('app/testing-module-install');
    File::deleteDirectory($this->root);
    File::ensureDirectoryExists($this->root);
});

afterEach(function () {
    foreach (['zz_tenant_probe_items', 'zz_tenant_probe_units', MigrationLedger::nameFor(INSTALL_PACKAGE)] as $table) {
        if (Schema::hasTable($table)) {
            Schema::drop($table);
        }
    }

    File::deleteDirectory(base_path('modules/'.INSTALL_FOLDER));
    File::deleteDirectory(PluginInstaller::backupRoot(INSTALL_FOLDER));
    File::deleteDirectory(PluginInstaller::stagingPath(INSTALL_FOLDER));
    File::deleteDirectory($this->root);
    ModuleManifests::clear();
});

test('a module whose table has no company_id is refused at install and rolled back', function () {
    $archive = tenantProbeArchive('1.0.0', withCompanyId: false);

    expect(fn () => app(PluginInstaller::class)->install($archive))
        ->toThrow(TenantBoundaryViolation::class, 'zz_tenant_probe_items');

    expect(Schema::hasTable('zz_tenant_probe_items'))->toBeFalse()
        ->and(is_dir(base_path('modules/'.INSTALL_FOLDER)))->toBeFalse()
        ->and(Plugin::query()->where('slug', 'zz-tenant-probe')->exists())->toBeFalse();
});

test('a table declared under global_tables is exempt from the company_id rule', function () {
    $plugin = app(PluginInstaller::class)->install(tenantProbeArchive('1.0.0', withCompanyId: true, globalUnits: true));

    expect($plugin->isMigrated())->toBeTrue()
        ->and(Schema::hasColumn('zz_tenant_probe_items', 'company_id'))->toBeTrue()
        ->and(Schema::hasColumn('zz_tenant_probe_units', 'company_id'))->toBeFalse()
        ->and($plugin->companyPlugins()->count())->toBe(0);
});

test('an update that breaks the tenant boundary puts the previous release back', function () {
    $installer = app(PluginInstaller::class);
    $plugin = $installer->install(tenantProbeArchive('1.0.0', withCompanyId: true));

    expect(fn () => $installer->update($plugin, tenantProbeArchive('2.0.0', withCompanyId: true, unscopedUnits: true)))
        ->toThrow(TenantBoundaryViolation::class, 'zz_tenant_probe_units');

    $manifest = json_decode(File::get(base_path('modules/'.INSTALL_FOLDER.'/lakasir.json')), true);

    expect($manifest['version'])->toBe('1.0.0')
        ->and($plugin->fresh()->version)->toBe('1.0.0')
        ->and(Schema::hasTable('zz_tenant_probe_units'))->toBeFalse()
        ->and(Schema::hasTable('zz_tenant_probe_items'))->toBeTrue();
});

test('an update is refused while another company has the module enabled', function () {
    $installer = app(PluginInstaller::class);
    $plugin = $installer->install(tenantProbeArchive('1.0.0', withCompanyId: true));

    $otherShop = Company::create(['name' => 'Other Shop']);
    $plugin->companyPlugins()->create(['company_id' => $otherShop->id, 'state' => CompanyPlugin::STATE_ENABLED]);

    expect(fn () => $installer->update($plugin, tenantProbeArchive('2.0.0', withCompanyId: true), Company::currentId()))
        ->toThrow(RuntimeException::class, 'still enabled for 1 other company');

    expect($plugin->fresh()->version)->toBe('1.0.0');
});

test('identity comes from lakasir.json, not from the composer autoload namespace', function () {
    $archive = tenantProbeZip([
        'composer.json' => json_encode([
            'name' => INSTALL_PACKAGE,
            'autoload' => ['psr-4' => ['Modules\\SomethingElse\\' => 'src']],
        ]),
        'lakasir.json' => json_encode(['api_version' => 1, 'slug' => 'zz-tenant-probe', 'title' => 'Tenant probe', 'version' => '3.1.0']),
        'src/'.INSTALL_FOLDER.'ServiceProvider.php' => '<?php',
    ]);

    $inspected = app(PluginArchiveInspector::class)->inspect($archive);

    expect($inspected->folder)->toBe(INSTALL_FOLDER)
        ->and($inspected->version)->toBe('3.1.0')
        ->and($inspected->manifest->title)->toBe('Tenant probe');
});

test('an archive without lakasir.json or with an unsupported api_version is refused', function (array $files, string $message) {
    expect(fn () => app(PluginArchiveInspector::class)->inspect(tenantProbeZip($files)))
        ->toThrow(RuntimeException::class, $message);
})->with([
    'no manifest' => [[
        'composer.json' => json_encode(['name' => INSTALL_PACKAGE]),
        'src/'.INSTALL_FOLDER.'ServiceProvider.php' => '<?php',
    ], 'no lakasir.json'],
    'api version 2' => [[
        'composer.json' => json_encode(['name' => INSTALL_PACKAGE]),
        'lakasir.json' => json_encode(['api_version' => 2, 'slug' => 'zz-tenant-probe', 'version' => '1.0.0']),
        'src/'.INSTALL_FOLDER.'ServiceProvider.php' => '<?php',
    ], 'api_version 2'],
    'bad slug' => [[
        'composer.json' => json_encode(['name' => INSTALL_PACKAGE]),
        'lakasir.json' => json_encode(['api_version' => 1, 'slug' => 'Zz_Probe', 'version' => '1.0.0']),
    ], 'slug'],
    'table both owned and global' => [[
        'composer.json' => json_encode(['name' => INSTALL_PACKAGE]),
        'lakasir.json' => json_encode([
            'api_version' => 1, 'slug' => 'zz-tenant-probe', 'version' => '1.0.0',
            'capabilities' => ['owns_tables' => ['units'], 'global_tables' => ['units']],
        ]),
    ], 'both as owned and as global'],
]);

test('the manifest cache is written, read instead of the disk, refreshed by the installer and cleared', function () {
    $this->artisan('lakasir-module:cache')->assertSuccessful();

    expect(ModuleManifests::isCached())->toBeTrue()
        ->and(ModuleManifests::find(INSTALL_FOLDER))->toBeNull();

    app(PluginInstaller::class)->install(tenantProbeArchive('1.0.0', withCompanyId: true));

    expect(ModuleManifests::find(INSTALL_FOLDER)?->version)->toBe('1.0.0');

    File::put(base_path('modules/'.INSTALL_FOLDER.'/lakasir.json'), json_encode([
        'api_version' => 1, 'slug' => 'zz-tenant-probe', 'version' => '9.9.9',
    ]));

    expect(ModuleManifests::find(INSTALL_FOLDER)?->version)->toBe('1.0.0');

    $this->artisan('lakasir-module:clear')->assertSuccessful();

    expect(ModuleManifests::isCached())->toBeFalse()
        ->and(ModuleManifests::find(INSTALL_FOLDER)?->version)->toBe('9.9.9');
});

function tenantProbeArchive(string $version, bool $withCompanyId, bool $globalUnits = false, bool $unscopedUnits = false): string
{
    $companyColumn = $withCompanyId ? "\$table->unsignedBigInteger('company_id')->index();" : '';

    $files = [
        'composer.json' => json_encode(['name' => INSTALL_PACKAGE, 'version' => $version]),
        'lakasir.json' => json_encode([
            'api_version' => 1,
            'slug' => 'zz-tenant-probe',
            'version' => $version,
            'capabilities' => [
                'owns_tables' => ['zz_tenant_probe_items'],
                'global_tables' => $globalUnits ? ['zz_tenant_probe_units'] : [],
            ],
        ]),
        'src/'.INSTALL_FOLDER.'ServiceProvider.php' => '<?php',
    ];

    // The migrator caches a migration file per path for the whole process,
    // so each variant needs a path of its own.
    $items = $withCompanyId ? '2026_01_01_000000_create_zz_tenant_probe_items_table' : '2026_01_01_000001_create_unscoped_zz_tenant_probe_items_table';
    $files["database/migrations/{$items}.php"] = tenantProbeMigration('zz_tenant_probe_items', $companyColumn);

    if ($globalUnits || $unscopedUnits) {
        $files['database/migrations/2026_01_02_000000_create_zz_tenant_probe_units_table.php'] = tenantProbeMigration('zz_tenant_probe_units', '');
    }

    return tenantProbeZip($files);
}

function tenantProbeMigration(string $table, string $columns): string
{
    return <<<PHP
    <?php

    use Illuminate\\Database\\Migrations\\Migration;
    use Illuminate\\Database\\Schema\\Blueprint;
    use Illuminate\\Support\\Facades\\Schema;

    return new class extends Migration
    {
        public function up(): void
        {
            Schema::create('{$table}', function (Blueprint \$table) {
                \$table->id();
                {$columns}
            });
        }

        public function down(): void
        {
            Schema::dropIfExists('{$table}');
        }
    };
    PHP;
}

/**
 * @param  array<string, string>  $files
 */
function tenantProbeZip(array $files): string
{
    $path = tempnam(storage_path('app/testing-module-install'), 'module-').'.zip';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

    foreach ($files as $name => $contents) {
        $zip->addFromString($name, $contents);
    }

    $zip->close();

    return $path;
}
