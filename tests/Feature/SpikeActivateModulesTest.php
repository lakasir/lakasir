<?php

use App\Http\Middleware\SetCurrentCompany;
use App\Models\Company;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Route;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

class SpikeThingResource extends Resource
{
    protected static ?string $model = Company::class;

    protected static ?string $slug = 'spike-things';

    public static function canAccess(): bool
    {
        return true;
    }

    public static function canViewAny(): bool
    {
        return true;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([]);
    }

    public static function getPages(): array
    {
        return ['index' => SpikeListThings::route('/')];
    }
}

class SpikeListThings extends ListRecords
{
    protected static string $resource = SpikeThingResource::class;
}

class SpikeActivateModules
{
    public static array $seen = [];

    public function handle($request, Closure $next)
    {
        $panel = Filament::getCurrentPanel();

        self::$seen['company'] = Company::currentId();
        self::$seen['panel'] = $panel?->getId();
        self::$seen['booted_before'] = (fn () => $this->isCurrentPanelBooted)->call(Filament::getFacadeRoot());

        $panel->resources([SpikeThingResource::class]);

        self::$seen['in_panel'] = in_array(SpikeThingResource::class, $panel->getResources(), true);
        self::$seen['route_exists'] = Route::has('filament.tenant.resources.spike-things.index');

        try {
            self::$seen['url'] = SpikeThingResource::getUrl();
        } catch (Throwable $e) {
            self::$seen['url'] = get_class($e);
        }

        return $next($request);
    }
}

function attachSpikeMiddleware(): void
{
    foreach (Route::getRoutes() as $route) {
        if (str_starts_with((string) $route->getName(), 'filament.tenant.')) {
            $middleware = $route->middleware();
            $position = array_search(SetCurrentCompany::class, $middleware, true);
            array_splice($middleware, $position + 1, 0, [SpikeActivateModules::class]);
            $route->action['middleware'] = $middleware;
            $route->computedMiddleware = null;
        }
    }
}

test('spike: a resource registered by middleware after SetCurrentCompany', function () {
    attachSpikeMiddleware();
    SpikeActivateModules::$seen = [];

    actingAs(User::firstOrFail());

    $dashboard = $this->get('/member');
    $dashboardSeen = SpikeActivateModules::$seen;

    SpikeActivateModules::$seen = [];
    $moduleRoute = $this->get('/member/spike-things');

    expect($dashboard->status())->toBe(200)
        ->and($dashboardSeen['company'])->toBe(Company::currentId())
        ->and($dashboardSeen['booted_before'])->toBeTrue()
        ->and($dashboardSeen['in_panel'])->toBeTrue()
        ->and($dashboardSeen['route_exists'])->toBeFalse()
        ->and($dashboardSeen['url'])->toBe(Symfony\Component\Routing\Exception\RouteNotFoundException::class)
        ->and($moduleRoute->status())->toBe(404)
        ->and(SpikeActivateModules::$seen)->toBe([]);
});

test('spike control: the same resource registered before routes load', function () {
    $panel = Filament::getPanel('tenant');
    $panel->resources([SpikeThingResource::class]);

    require base_path('vendor/filament/filament/routes/web.php');
    Route::getRoutes()->refreshNameLookups();

    actingAs(User::firstOrFail());

    $this->get('/member/spike-things')->assertOk();
});
