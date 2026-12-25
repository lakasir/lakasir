<?php

use App\Livewire\App\Tables\Form;
use App\Livewire\App\Tables\Index;
use App\Models\Tenants\Table;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

test('the table list renders and searches', function () {
    actingAs(adminLaneOwner());
    Table::create(['number' => 'Meja Teras']);
    Table::create(['number' => 'Meja Lantai Dua']);

    get(route('app.tables.index'))->assertOk()->assertSee('Meja Teras')->assertSee('Meja Lantai Dua');

    Livewire::test(Index::class)->set('search', 'Lantai')->assertSee('Meja Lantai Dua')->assertDontSee('Meja Teras');
});

test('tables are forbidden without read table', function () {
    actingAs(adminLaneUser());

    get(route('app.tables.index'))->assertForbidden();
});

test('editing a table needs update table', function () {
    $table = Table::create(['number' => 'C3']);
    actingAs(adminLaneUser([
        'read table',
        'create table',
    ]));

    get(route('app.tables.create'))->assertOk();
    get(route('app.tables.edit', ['record' => $table->id]))->assertForbidden();
});

test('a table is created and updated', function () {
    actingAs(adminLaneOwner());

    Livewire::test(Form::class)
        ->call('save')
        ->assertHasErrors('form.number')
        ->set('form.number', 'T-10')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('app.tables.index'));

    $table = Table::where('number', 'T-10')->firstOrFail();

    Livewire::test(Form::class, ['record' => $table->id])
        ->set('form.number', 'T-11')
        ->call('save')
        ->assertHasNoErrors();

    expect($table->fresh()->number)->toBe('T-11');
});
