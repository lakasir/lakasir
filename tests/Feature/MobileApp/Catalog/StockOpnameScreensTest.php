<?php

use App\Constants\StockOpnameStatus;
use App\Features\StockOpname as StockOpnameFeature;
use App\Livewire\App\StockOpnames\Form;
use App\Livewire\App\StockOpnames\Index;
use App\Livewire\App\StockOpnames\Show;
use App\Models\Tenants\StockOpname;
use App\Models\Tenants\StockOpnameItem;
use App\Models\Tenants\User;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Feature::activate(StockOpnameFeature::class);
});

function catalogLaneOpname(array $attributes = []): StockOpname
{
    return StockOpname::create(array_merge([
        'number' => 'SO-TEST-'.uniqid(),
        'pic' => 'Owner',
        'date' => now()->toDateString(),
        'status' => StockOpnameStatus::pending,
    ], $attributes));
}

test('the stock opname list renders and filters by status', function () {
    actingAs(User::firstOrFail());
    catalogLaneOpname(['number' => 'SO-PENDING']);
    catalogLaneOpname([
        'number' => 'SO-REVIEW',
        'status' => StockOpnameStatus::reviewing,
    ]);

    get(route('app.stock-opnames.index'))->assertOk()->assertSee('SO-PENDING')->assertSee('SO-REVIEW');

    Livewire::test(Index::class)
        ->set('filters.status', StockOpnameStatus::reviewing)
        ->assertSee('SO-REVIEW')
        ->assertDontSee('SO-PENDING');
});

test('the stock opname screens need read stock opname', function () {
    actingAs(catalogLaneUser());

    get(route('app.stock-opnames.index'))->assertForbidden();
});

test('the stock opname screens are forbidden while the flag is off', function () {
    actingAs(User::firstOrFail());
    Feature::deactivate(StockOpnameFeature::class);

    get(route('app.stock-opnames.index'))->assertForbidden();
});

test('a stock opname is created with a generated number and the signed-in PIC', function () {
    actingAs($user = User::firstOrFail());

    Livewire::test(Form::class)
        ->set('form.date', '')
        ->call('save')
        ->assertHasErrors('form.date')
        ->set('form.date', now()->toDateString())
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    $opname = StockOpname::latest('id')->firstOrFail();

    expect($opname->number)->toStartWith('SO-')
        ->and((int) $opname->user_id)->toBe($user->id)
        ->and($opname->status)->toBe(StockOpnameStatus::pending);
});

test('scanning a barcode counts the product, and approving adjusts the stock', function () {
    actingAs(User::firstOrFail());
    $product = catalogLaneProduct(['stock' => 10]);
    $code = $product->barcodes()->value('code');
    $opname = catalogLaneOpname();

    $component = Livewire::test(Show::class, ['record' => $opname->id])
        ->call('addByBarcode', $code)
        ->call('addByBarcode', $code);

    $item = StockOpnameItem::where('stock_opname_id', $opname->id)->firstOrFail();
    expect((float) $item->actual_stock)->toBe(2.0)
        ->and((float) $item->missing_stock)->toBe(8.0);

    $component->call('addByBarcode', 'nope')->assertDispatched('app-toast', type: 'danger');

    $component->call('openStatusSheet')
        ->set('status', StockOpnameStatus::approved)
        ->call('updateStatus')
        ->assertHasNoErrors();

    expect($opname->fresh()->status)->toBe(StockOpnameStatus::approved)
        ->and((float) $product->fresh()->stocks()->sum('stock'))->toBe(2.0);
});

test('approving needs items and the approve permission', function () {
    actingAs(User::firstOrFail());
    $opname = catalogLaneOpname();

    Livewire::test(Show::class, ['record' => $opname->id])
        ->set('status', StockOpnameStatus::approved)
        ->call('updateStatus')
        ->assertDispatched('app-toast', type: 'danger');
    expect($opname->fresh()->status)->toBe(StockOpnameStatus::pending);

    actingAs(catalogLaneUser([
        'read stock opname',
        'update stock opname',
    ]));

    Livewire::test(Show::class, ['record' => $opname->id])
        ->set('status', StockOpnameStatus::approved)
        ->call('updateStatus')
        ->assertHasErrors('status');
});

test('items are added, edited and deleted from the sheet', function () {
    actingAs(User::firstOrFail());
    $product = catalogLaneProduct(['stock' => 7]);
    $opname = catalogLaneOpname();

    $component = Livewire::test(Show::class, ['record' => $opname->id])
        ->call('openItemSheet')
        ->set('itemForm.product_id', $product->id)
        ->assertSet('itemForm.current_stock', 7.0)
        ->set('itemForm.adjustment_type', 'lost')
        ->set('itemForm.actual_stock', 5)
        ->assertSet('itemForm.missing_stock', 2.0)
        ->call('saveItem')
        ->assertHasNoErrors();

    $item = StockOpnameItem::where('stock_opname_id', $opname->id)->firstOrFail();
    expect($item->adjustment_type)->toBe('lost')->and((float) $item->missing_stock)->toBe(2.0);

    $component->call('openItemSheet', $item->id)
        ->set('itemForm.actual_stock', 7)
        ->call('saveItem')
        ->assertHasNoErrors();
    expect((float) $item->fresh()->missing_stock)->toBe(0.0);

    $component->call('deleteItem', $item->id);
    expect(StockOpnameItem::find($item->id))->toBeNull();
});

test('an approved stock opname is read only', function () {
    actingAs(User::firstOrFail());
    $opname = catalogLaneOpname(['status' => StockOpnameStatus::approved]);

    get(route('app.stock-opnames.show', ['record' => $opname->id]))->assertOk()->assertDontSee(route('app.stock-opnames.edit', ['record' => $opname->id]));

    Livewire::test(Form::class, ['record' => $opname->id])
        ->assertRedirect(route('app.stock-opnames.show', ['record' => $opname->id]));

    Livewire::test(Show::class, ['record' => $opname->id])
        ->call('openItemSheet')
        ->assertForbidden();
});

test('only the PIC deletes a stock opname', function () {
    actingAs(User::firstOrFail());
    $opname = catalogLaneOpname();

    actingAs(catalogLaneUser([
        'read stock opname',
        'delete stock opname',
    ]));
    Livewire::test(Show::class, ['record' => $opname->id])
        ->call('deleteRecord', $opname->id)
        ->assertDispatched('app-toast', type: 'danger');
    expect(StockOpname::find($opname->id))->not->toBeNull();

    actingAs(User::firstOrFail());
    Livewire::test(Show::class, ['record' => $opname->id])
        ->call('deleteRecord', $opname->id)
        ->assertRedirect(route('app.stock-opnames.index'));
    expect(StockOpname::find($opname->id))->toBeNull();
});
