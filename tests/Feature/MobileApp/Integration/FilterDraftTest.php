<?php

use App\Constants\StockOpnameStatus;
use App\Features\ProductStock;
use App\Features\StockOpname as StockOpnameFeature;
use App\Livewire\App\Products\Index as ProductIndex;
use App\Livewire\App\StockOpnames\Index as StockOpnameIndex;
use App\Models\Tenants\Category;
use App\Models\Tenants\Product;
use App\Models\Tenants\StockOpname;
use App\Models\Tenants\User;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

function filterDraftLaneProducts(): array
{
    $food = Category::factory()->create(['name' => 'Makanan']);
    $drink = Category::factory()->create(['name' => 'Minuman']);
    Product::factory()->create([
        'name' => 'Nasi Uduk',
        'category_id' => $food->id,
        'is_non_stock' => false,
        'stock' => 5,
    ]);
    Product::factory()->create([
        'name' => 'Teh Manis',
        'category_id' => $drink->id,
        'is_non_stock' => false,
        'stock' => 5,
    ]);

    return [
        $food,
        $drink,
    ];
}

test('changing a field in the filter sheet does not filter until apply', function () {
    Feature::activate(ProductStock::class);
    actingAs(User::firstOrFail());
    [, $drink] = filterDraftLaneProducts();

    Livewire::test(ProductIndex::class)
        ->set('filterDraft.category_id', (string) $drink->id)
        ->assertSet('filters', [])
        ->assertSee('Nasi Uduk')
        ->assertSee('Teh Manis')
        ->call('applyFilterDraft')
        ->assertSet('filters', ['category_id' => (string) $drink->id])
        ->assertSee('Teh Manis')
        ->assertDontSee('Nasi Uduk')
        ->assertSee('data-test="filter-chip-category_id"', false);
});

test('a draft that is not applied is discarded and never reaches the list', function () {
    Feature::activate(ProductStock::class);
    actingAs(User::firstOrFail());
    [$food, $drink] = filterDraftLaneProducts();

    Livewire::test(ProductIndex::class)
        ->set('filters.category_id', (string) $food->id)
        ->assertSet('filterDraft', ['category_id' => (string) $food->id])
        ->set('filterDraft.category_id', (string) $drink->id)
        ->set('filters.show', '1')
        ->assertSet('filterDraft', [
            'category_id' => (string) $food->id,
            'show' => '1',
        ])
        ->assertSee('Nasi Uduk')
        ->assertDontSee('Teh Manis')
        ->assertSeeHtml('$wire.filterDraft = { ...JSON.parse(JSON.stringify($wire.filters');
});

test('reset clears the draft and the active filters, a chip removes its filter at once', function () {
    Feature::activate(ProductStock::class);
    actingAs(User::firstOrFail());
    [$food] = filterDraftLaneProducts();

    Livewire::test(ProductIndex::class)
        ->set('filterDraft.category_id', (string) $food->id)
        ->set('filterDraft.show', '1')
        ->call('applyFilterDraft')
        ->assertDontSee('Teh Manis')
        ->call('clearFilter', 'category_id')
        ->assertSet('filters', ['show' => '1'])
        ->assertSet('filterDraft', ['show' => '1'])
        ->assertSee('Teh Manis')
        ->set('filterDraft.category_id', (string) $food->id)
        ->call('resetFilters')
        ->assertSet('filters', [])
        ->assertSet('filterDraft', []);
});

test('the draft starts from the filters in the URL and apply drops blank values', function () {
    Feature::activate(StockOpnameFeature::class);
    actingAs(User::firstOrFail());
    StockOpname::create([
        'number' => 'SO-DRAFT-A',
        'pic' => 'Owner',
        'date' => now()->toDateString(),
        'status' => StockOpnameStatus::pending,
    ]);
    StockOpname::create([
        'number' => 'SO-DRAFT-B',
        'pic' => 'Owner',
        'date' => now()->toDateString(),
        'status' => StockOpnameStatus::reviewing,
    ]);

    Livewire::withQueryParams(['f' => ['status' => StockOpnameStatus::reviewing]])
        ->test(StockOpnameIndex::class)
        ->assertSet('filterDraft', ['status' => StockOpnameStatus::reviewing])
        ->assertDontSee('SO-DRAFT-A')
        ->set('filterDraft.status', '')
        ->assertDontSee('SO-DRAFT-A')
        ->call('applyFilterDraft')
        ->assertSet('filters', [])
        ->assertSee('SO-DRAFT-A')
        ->assertSee('SO-DRAFT-B');
});

test('every list filter sheet binds the draft, not live filters', function () {
    $views = glob(resource_path('views/livewire/app/*/index.blade.php'));
    $sheets = 0;

    foreach ($views as $view) {
        $source = file_get_contents($view);

        expect($source)->not->toMatch('/<x-ui\.sheet name="[^"]*filters"/');

        preg_match_all('/<x-ui\.filter-sheet[\s\S]*?<\/x-ui\.filter-sheet>/', $source, $matches);

        foreach ($matches[0] as $sheet) {
            $sheets++;
            expect($sheet)->not->toContain('wire:model.live')
                ->and($sheet)->not->toContain('"filters.')
                ->and($sheet)->toContain('wire:model="filterDraft.');
        }
    }

    expect($sheets)->toBeGreaterThanOrEqual(8);
});
