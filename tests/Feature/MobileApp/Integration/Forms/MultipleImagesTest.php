<?php

use App\Livewire\App\Products\Form;
use App\Models\Tenants\Category;
use App\Models\Tenants\Product;
use App\Models\Tenants\UploadedFile as StoredFile;
use App\Models\Tenants\User;
use App\Services\Tenants\ProductService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Storage::fake('public');
    config(['filesystems.upload_disk' => 'public']);
});

function formsIntegrationStoredImage(string $path, string $originalName): string
{
    Storage::disk('public')->put($path, UploadedFile::fake()->image($originalName)->getContent());
    (new ProductService)->handleCreateUploadedFile([$path => $originalName]);

    return $path;
}

test('a product is created with several images stored like the filament upload', function () {
    actingAs(User::firstOrFail());
    $category = Category::create(['name' => 'Snack']);

    Livewire::test(Form::class)
        ->set('form.name', 'Keripik')
        ->set('form.category_id', $category->id)
        ->set('form.unit', 'bks')
        ->set('form.stock', 5)
        ->set('form.selling_price', 12000)
        ->set('photos', [
            UploadedFile::fake()->image('depan.jpg'),
            UploadedFile::fake()->image('belakang.png'),
        ])
        ->assertSee('data-test="image-remove-new-1"', false)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    $product = Product::where('name', 'Keripik')->firstOrFail();

    expect($product->hero_images)->toHaveCount(2)
        ->and($product->hero_images[0])->toStartWith('product/')
        ->and($product->hero_images[1])->toEndWith('.png')
        ->and(StoredFile::whereIn('relative_path', $product->hero_images)->pluck('original_name', 'relative_path')->all())
        ->toBe([
            $product->hero_images[0] => 'depan.jpg',
            $product->hero_images[1] => 'belakang.png',
        ])
        ->and(StoredFile::where('relative_path', $product->hero_images[0])->value('disk'))->toBe('public');

    foreach ($product->hero_images as $path) {
        Storage::disk('public')->assertExists($path);
    }
});

test('a non image upload is rejected', function () {
    actingAs(User::firstOrFail());

    Livewire::test(Form::class)
        ->set('form.name', 'Keripik')
        ->set('form.category_id', Category::create(['name' => 'Snack'])->id)
        ->set('form.unit', 'bks')
        ->set('form.selling_price', 12000)
        ->set('photos', [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])
        ->call('save')
        ->assertHasErrors('photos.0');

    expect(Product::where('name', 'Keripik')->exists())->toBeFalse();
});

test('editing a product removes and adds images and keeps the saved order', function () {
    actingAs(User::firstOrFail());
    $first = formsIntegrationStoredImage('product/first.jpg', 'first.jpg');
    $second = formsIntegrationStoredImage('product/second.jpg', 'second.jpg');
    $third = formsIntegrationStoredImage('product/third.jpg', 'third.jpg');
    $product = formsIntegrationProduct();
    $product->hero_images = [
        $first,
        $second,
        $third,
    ];
    $product->save();

    get(route('app.products.edit', ['record' => $product->id]))
        ->assertOk()
        ->assertSee('data-test="image-grid-photos"', false)
        ->assertSee(Storage::disk('public')->url($second), false);

    Livewire::test(Form::class, ['record' => $product->id])
        ->assertSet('images', [
            $first,
            $second,
            $third,
        ])
        ->call('removeImage', $second)
        ->assertSet('images', [
            $first,
            $third,
        ])
        ->set('photos', [UploadedFile::fake()->image('baru.jpg')])
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    $images = $product->fresh()->hero_images;

    expect($images)->toHaveCount(3)
        ->and(array_slice($images, 0, 2))->toBe([
            $first,
            $third,
        ])
        ->and(StoredFile::where('relative_path', $second)->exists())->toBeFalse()
        ->and(StoredFile::where('relative_path', $images[2])->value('original_name'))->toBe('baru.jpg');

    Storage::disk('public')->assertMissing($second);
    Storage::disk('public')->assertExists($first);
    Storage::disk('public')->assertExists($images[2]);
});

test('saving without touching the images leaves them alone', function () {
    actingAs(User::firstOrFail());
    $first = formsIntegrationStoredImage('product/only.jpg', 'only.jpg');
    $product = formsIntegrationProduct();
    $product->hero_images = [$first];
    $product->save();

    Livewire::test(Form::class, ['record' => $product->id])
        ->set('form.name', 'Kopi Robusta')
        ->call('save')
        ->assertHasNoErrors();

    expect($product->fresh()->hero_images)->toBe([$first])
        ->and($product->fresh()->name)->toBe('Kopi Robusta');
    Storage::disk('public')->assertExists($first);
});
