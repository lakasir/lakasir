<?php

use App\Filament\Imports\ProductImporter;
use App\Models\Tenants\User;
use Filament\Actions\Imports\Models\Import;
use Tests\RefreshDatabaseWithTenant;

uses(RefreshDatabaseWithTenant::class);

test('an import keeps the path of a file in a deep folder', function () {
    $path = '/home/u123456789/'.str_repeat('folder/', 60).'products.csv';
    $import = new Import;
    $import->user()->associate(User::firstOrFail());
    $import->forceFill([
        'file_name' => 'products.csv',
        'file_path' => $path,
        'importer' => ProductImporter::class,
        'total_rows' => 1,
    ])->save();

    expect($import->fresh()->file_path)->toBe($path);
});
