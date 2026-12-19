<?php

use App\Models\Company;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Lakasir\LakasirModule\Models\CompanyPlugin;
use Lakasir\LakasirModule\Models\Plugin;
use Lakasir\LakasirModule\Plugins\ModuleEnablement;
use Lakasir\LakasirModule\Plugins\PluginInstaller;
use Tests\RefreshDatabaseWithTenant;

uses(RefreshDatabaseWithTenant::class);

const ENABLEMENT_FOLDER = 'ZzEnableProbe';

beforeEach(function () {
    $this->shop = Company::firstOrFail();
    $this->otherShop = Company::create(['name' => 'Other Shop']);
    $this->shop->makeCurrent();

    $this->plugin = Plugin::create([
        'slug' => 'zz-enable-probe',
        'name' => 'lakasir/zz-enable-probe',
        'folder_name' => ENABLEMENT_FOLDER,
        'version' => '1.0.0',
        'source' => Plugin::SOURCE_UPLOAD,
        'manifest' => [
            'api_version' => 1,
            'slug' => 'zz-enable-probe',
            'version' => '1.0.0',
            'capabilities' => ['owns_tables' => ['zz_enable_probe']],
        ],
    ]);

    $this->enablement = app(ModuleEnablement::class);
});

afterEach(function () {
    if (Schema::hasTable('zz_enable_probe')) {
        Schema::drop('zz_enable_probe');
    }

    File::deleteDirectory(base_path('modules/'.ENABLEMENT_FOLDER));
});

test('enabling for one company writes one row, and the other company has none until it enables', function () {
    $this->enablement->enable($this->plugin, $this->shop->id);

    expect($this->plugin->companyPlugins()->pluck('company_id')->all())->toBe([$this->shop->id])
        ->and($this->plugin->stateFor($this->shop->id))->toBe(CompanyPlugin::STATE_ENABLED)
        ->and($this->plugin->stateFor($this->otherShop->id))->toBe(CompanyPlugin::STATE_PENDING);

    $this->enablement->enable($this->plugin, $this->otherShop->id);

    expect($this->plugin->companyPlugins()->orderBy('company_id')->pluck('company_id')->all())
        ->toBe([$this->shop->id, $this->otherShop->id]);
});

test('disabling for a company that never enabled the module writes nothing', function () {
    expect($this->enablement->disable($this->plugin, $this->otherShop->id))->toBeNull()
        ->and($this->plugin->companyPlugins()->count())->toBe(0);
});

test('state goes pending to enabled to disabled and back, keeping the first enable time', function () {
    $record = $this->plugin->companyPlugins()->create(['company_id' => $this->shop->id]);

    expect($record->fresh()->state)->toBe(CompanyPlugin::STATE_PENDING);

    $this->travelTo(now()->subDay());
    $enabled = $this->enablement->enable($this->plugin, $this->shop->id);
    $firstEnabledAt = $enabled->enabled_at;
    $this->travelBack();

    expect($enabled->state)->toBe(CompanyPlugin::STATE_ENABLED)
        ->and($firstEnabledAt)->not->toBeNull();

    $disabled = $this->enablement->disable($this->plugin, $this->shop->id);

    expect($disabled->state)->toBe(CompanyPlugin::STATE_DISABLED);

    $again = $this->enablement->enable($this->plugin, $this->shop->id);

    expect($again->state)->toBe(CompanyPlugin::STATE_ENABLED)
        ->and($again->enabled_at->equalTo($firstEnabledAt))->toBeTrue()
        ->and($this->plugin->companyPlugins()->count())->toBe(1);

    expect(fn () => $again->transitionTo(CompanyPlugin::STATE_PENDING))->toThrow(RuntimeException::class);
});

test('uninstall is refused only when another company has the module enabled, not merely a row', function () {
    $installer = app(PluginInstaller::class);

    $this->plugin->companyPlugins()->create(['company_id' => $this->otherShop->id, 'state' => CompanyPlugin::STATE_PENDING]);
    $this->enablement->enable($this->plugin, $this->shop->id);

    $installer->uninstall($this->plugin, $this->shop->id);

    expect($this->plugin->fresh()->removed_at)->not->toBeNull()
        ->and($this->plugin->stateFor($this->shop->id))->toBe(CompanyPlugin::STATE_DISABLED)
        ->and($this->plugin->stateFor($this->otherShop->id))->toBe(CompanyPlugin::STATE_PENDING);

    $this->plugin->forceFill(['removed_at' => null])->save();
    $this->plugin->companyPlugins()->where('company_id', $this->otherShop->id)->update(['state' => CompanyPlugin::STATE_ENABLED]);

    expect(fn () => $installer->uninstall($this->plugin, $this->shop->id))
        ->toThrow(RuntimeException::class, 'still enabled for 1 other company');

    expect($this->plugin->fresh()->removed_at)->toBeNull();
});

test('a company can uninstall and purge without touching another company its rows', function () {
    zzEnableProbeTable();

    $this->enablement->enable($this->plugin, $this->shop->id);
    $this->enablement->enable($this->plugin, $this->otherShop->id);
    $this->enablement->disable($this->plugin, $this->otherShop->id);

    DB::table('zz_enable_probe')->insert([
        ['company_id' => $this->shop->id],
        ['company_id' => $this->otherShop->id],
    ]);

    $installer = app(PluginInstaller::class);
    $installer->uninstall($this->plugin, $this->shop->id);
    $installer->purge($this->plugin->fresh(), ['zz_enable_probe'], $this->shop->id);

    expect(Schema::hasTable('zz_enable_probe'))->toBeTrue()
        ->and(DB::table('zz_enable_probe')->pluck('company_id')->all())->toBe([$this->otherShop->id])
        ->and($this->plugin->companyPlugins()->pluck('company_id')->all())->toBe([$this->otherShop->id])
        ->and($this->plugin->stateFor($this->otherShop->id))->toBe(CompanyPlugin::STATE_DISABLED);
});

test('a rollback is refused while another company has the module enabled', function () {
    $this->enablement->enable($this->plugin, $this->otherShop->id);

    $installer = app(PluginInstaller::class);

    expect(fn () => $installer->rollback($this->plugin, $this->shop->id))
        ->toThrow(RuntimeException::class, 'still enabled for 1 other company');
});

test('the first company to enable the module claims its unscoped rows, later companies do not', function () {
    zzEnableProbeTable();

    DB::table('zz_enable_probe')->insert([['company_id' => null], ['company_id' => null]]);

    $this->enablement->enable($this->plugin, $this->shop->id);

    DB::table('zz_enable_probe')->insert(['company_id' => null]);

    $this->enablement->enable($this->plugin, $this->otherShop->id);

    expect(DB::table('zz_enable_probe')->where('company_id', $this->shop->id)->count())->toBe(2)
        ->and(DB::table('zz_enable_probe')->where('company_id', $this->otherShop->id)->count())->toBe(0)
        ->and(DB::table('zz_enable_probe')->whereNull('company_id')->count())->toBe(1);
});

test('migrating records the result on the installation and writes no company rows', function () {
    File::ensureDirectoryExists(base_path('modules/'.ENABLEMENT_FOLDER));

    app(PluginInstaller::class)->migrate($this->plugin);

    expect($this->plugin->fresh()->isMigrated())->toBeTrue()
        ->and($this->plugin->companyPlugins()->count())->toBe(0);
});

test('the enable and disable commands act on one company with --company', function () {
    File::ensureDirectoryExists(base_path('modules/'.ENABLEMENT_FOLDER));

    $this->artisan('lakasir-module:enable', ['slug' => ENABLEMENT_FOLDER, '--company' => $this->otherShop->id])
        ->assertSuccessful();

    expect($this->plugin->stateFor($this->otherShop->id))->toBe(CompanyPlugin::STATE_ENABLED)
        ->and($this->plugin->stateFor($this->shop->id))->toBe(CompanyPlugin::STATE_PENDING);

    $this->artisan('lakasir-module:disable', ['slug' => ENABLEMENT_FOLDER, '--company' => $this->otherShop->id])
        ->assertSuccessful();

    expect($this->plugin->stateFor($this->otherShop->id))->toBe(CompanyPlugin::STATE_DISABLED);

    $this->artisan('lakasir-module:enable', ['slug' => ENABLEMENT_FOLDER, '--company' => 999999])
        ->assertFailed();
});

test('enabling a module that was put in modules/ by hand registers it without making it removable', function () {
    $this->plugin->delete();

    File::ensureDirectoryExists(base_path('modules/'.ENABLEMENT_FOLDER));
    File::put(base_path('modules/'.ENABLEMENT_FOLDER.'/lakasir.json'), json_encode([
        'api_version' => 1,
        'slug' => 'zz-enable-probe',
        'title' => 'Enable probe',
        'version' => '0.1.0',
    ]));

    $plugin = $this->enablement->pluginFor(ENABLEMENT_FOLDER);
    $this->enablement->enable($plugin, $this->shop->id);

    expect($plugin->slug)->toBe('zz-enable-probe')
        ->and($plugin->title)->toBe('Enable probe')
        ->and($plugin->source)->toBe(Plugin::SOURCE_LOCAL)
        ->and($plugin->stateFor($this->shop->id))->toBe(CompanyPlugin::STATE_ENABLED);
});

function zzEnableProbeTable(): void
{
    Schema::dropIfExists('zz_enable_probe');

    Schema::create('zz_enable_probe', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('company_id')->nullable();
    });
}
