<?php

use App\Livewire\App\Products\Import;
use App\Models\Tenants\User;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabaseWithTenant::class);

test('the import screen renders the csv file input', function () {
    actingAs(User::firstOrFail());

    get(route('app.products.import'))
        ->assertOk()
        ->assertSee('data-test="import-file"', false)
        ->assertSee('accept=".csv,text/csv"', false)
        ->assertSee(__('Choose a CSV file'));
});

test('the file input shows the picked csv and clearing it resets the mapping', function () {
    actingAs(User::firstOrFail());
    $csv = "name,category,unit,selling_price\nMie Goreng,Makanan,pcs,3500\n";

    Livewire::test(Import::class)
        ->set('file', UploadedFile::fake()->createWithContent('products.csv', $csv))
        ->assertSee('products.csv')
        ->assertSee('data-test="file-clear-file"', false)
        ->assertSet('csvColumns', [
            'name',
            'category',
            'unit',
            'selling_price',
        ])
        ->assertSet('columnMap.name', 'name')
        ->set('file', null)
        ->assertHasNoErrors()
        ->assertSet('csvColumns', [])
        ->assertSet('columnMap', [])
        ->assertDontSee('data-test="file-clear-file"', false);
});

test('a file that is not a csv is rejected on the file input key', function () {
    actingAs(User::firstOrFail());

    Livewire::test(Import::class)
        ->set('file', UploadedFile::fake()->image('photo.png'))
        ->assertHasErrors('file');
});
