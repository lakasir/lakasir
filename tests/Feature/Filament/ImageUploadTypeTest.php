<?php

use App\Constants\ImageUpload;
use App\Filament\Tenant\Resources\PurchasingResource\Pages\CreatePurchasing;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    actingAs(User::first());
    Filament::setCurrentPanel(Filament::getPanel('tenant'));
});

test('an svg image upload is rejected', function () {
    $svg = UploadedFile::fake()->createWithContent(
        'invoice.svg',
        '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(document.domain)</script></svg>',
    );

    Livewire::test(CreatePurchasing::class)
        ->fillForm([
            'image' => $svg,
        ])
        ->call('create')
        ->assertHasFormErrors([
            'image',
        ]);
});

test('a raster image upload is accepted', function () {
    Livewire::test(CreatePurchasing::class)
        ->fillForm([
            'image' => UploadedFile::fake()->image('invoice.png'),
        ])
        ->call('create')
        ->assertHasNoFormErrors([
            'image',
        ]);
});

test('svg is not an accepted image type', function () {
    expect(ImageUpload::ACCEPTED_MIME_TYPES)->not->toContain('image/svg+xml')
        ->and(config('livewire.temporary_file_upload.preview_mimes'))->not->toContain('svg');
});

test('every image upload field restricts its file types', function () {
    $files = collect(File::allFiles(app_path()))
        ->filter(fn (SplFileInfo $file): bool => str_contains($file->getContents(), '->image()'));

    expect($files)->not->toBeEmpty();

    $files->each(function (SplFileInfo $file) {
        $contents = $file->getContents();

        expect(substr_count($contents, '->acceptedFileTypes(ImageUpload::ACCEPTED_MIME_TYPES)'))
            ->toBe(substr_count($contents, '->image()'), $file->getRelativePathname());
    });
});
