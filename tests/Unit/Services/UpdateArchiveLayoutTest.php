<?php

use App\Services\UpdateArchiveLayout;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->path = sys_get_temp_dir().'/lakasir-archive-'.uniqid();
    File::ensureDirectoryExists($this->path);
});

afterEach(function () {
    File::deleteDirectory($this->path);
});

test('detects the standard layout', function () {
    File::put($this->path.'/version.txt', '1.2.0');

    $layout = UpdateArchiveLayout::detect($this->path);

    expect($layout->isShared())->toBeFalse()
        ->and($layout->appSource())->toBe($this->path)
        ->and($layout->publicSource())->toBeNull();
});

test('detects the shared layout', function () {
    File::ensureDirectoryExists($this->path.'/lakasir_app');
    File::ensureDirectoryExists($this->path.'/public_html');

    $layout = UpdateArchiveLayout::detect($this->path);

    expect($layout->isShared())->toBeTrue()
        ->and($layout->appSource())->toBe($this->path.'/lakasir_app')
        ->and($layout->publicSource())->toBe($this->path.'/public_html');
});

test('detects the standard layout from a partial shared tree', function () {
    File::ensureDirectoryExists($this->path.'/lakasir_app');

    $layout = UpdateArchiveLayout::detect($this->path);

    expect($layout->isShared())->toBeFalse()
        ->and($layout->appSource())->toBe($this->path);
});

test('accepts a shared archive on a shared install', function () {
    File::ensureDirectoryExists($this->path.'/lakasir_app');
    File::ensureDirectoryExists($this->path.'/public_html');

    UpdateArchiveLayout::detect($this->path)->assertMatchesInstall('/home/user/public_html');

    expect(true)->toBeTrue();
});

test('accepts a standard archive on a standard install', function () {
    UpdateArchiveLayout::detect($this->path)->assertMatchesInstall('');

    expect(true)->toBeTrue();
});

test('refuses a shared archive on an install without PUBLIC_PATH', function () {
    File::ensureDirectoryExists($this->path.'/lakasir_app');
    File::ensureDirectoryExists($this->path.'/public_html');

    UpdateArchiveLayout::detect($this->path)->assertMatchesInstall('');
})->throws(InvalidArgumentException::class, 'shared-hosting archive');

test('refuses a standard archive on an install with PUBLIC_PATH', function () {
    UpdateArchiveLayout::detect($this->path)->assertMatchesInstall('/home/user/public_html');
})->throws(InvalidArgumentException::class, 'standard archive');
