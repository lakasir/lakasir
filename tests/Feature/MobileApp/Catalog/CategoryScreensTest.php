<?php

use App\Livewire\App\Categories\Form;
use App\Livewire\App\Categories\Index;
use App\Models\Tenants\Category;
use App\Models\Tenants\User;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

test('the category list renders and searches', function () {
    actingAs(User::firstOrFail());
    Category::create(['name' => 'Minuman']);
    Category::create(['name' => 'Makanan']);

    get(route('app.categories.index'))->assertOk()->assertSee('Minuman')->assertSee('Makanan');

    Livewire::test(Index::class)
        ->set('search', 'Minum')
        ->assertSee('Minuman')
        ->assertDontSee('Makanan');
});

test('the category list needs read category', function () {
    actingAs(catalogLaneUser());

    get(route('app.categories.index'))->assertForbidden();
});

test('category create and edit need their own permission', function () {
    $category = Category::create(['name' => 'Minuman']);
    actingAs(catalogLaneUser(['read category']));

    get(route('app.categories.index'))->assertOk();
    get(route('app.categories.create'))->assertForbidden();
    get(route('app.categories.edit', ['record' => $category->id]))->assertForbidden();
});

test('a category is created, renamed and deleted', function () {
    actingAs(User::firstOrFail());

    Livewire::test(Form::class)
        ->call('save')
        ->assertHasErrors('form.name')
        ->set('form.name', 'Bumbu')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('app.categories.index'));

    $category = Category::where('name', 'Bumbu')->firstOrFail();

    Livewire::test(Form::class, ['record' => $category->id])
        ->set('form.name', 'Bumbu Dapur')
        ->call('save')
        ->assertHasNoErrors();
    expect($category->fresh()->name)->toBe('Bumbu Dapur');

    Livewire::test(Form::class, ['record' => $category->id])
        ->call('confirmDelete', $category->id, $category->name)
        ->assertDispatched('app-confirm')
        ->call('deleteRecord', $category->id)
        ->assertRedirect(route('app.categories.index'));
    expect(Category::find($category->id))->toBeNull();
});

test('categories are bulk deleted', function () {
    actingAs(User::firstOrFail());
    $a = Category::create(['name' => 'A']);
    $b = Category::create(['name' => 'B']);

    Livewire::test(Index::class)
        ->call('toggleSelected', $a->id)
        ->call('toggleSelected', $b->id)
        ->call('deleteSelected')
        ->assertDispatched('app-toast');

    expect(Category::whereKey([
        $a->id,
        $b->id,
    ])->count())->toBe(0);
});
