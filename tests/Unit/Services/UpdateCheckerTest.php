<?php

use App\Services\UpdateChecker;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->versionPath = base_path('version.txt');
    $this->hasOriginalVersionFile = File::exists($this->versionPath);
    $this->originalVersionContent = $this->hasOriginalVersionFile ? File::get($this->versionPath) : null;
});

afterEach(function () {
    if ($this->hasOriginalVersionFile) {
        File::put($this->versionPath, (string) $this->originalVersionContent);

        return;
    }

    if (File::exists($this->versionPath)) {
        File::delete($this->versionPath);
    }
});

test('it returns 0.0.0 when version file does not exist', function () {
    if (File::exists($this->versionPath)) {
        File::delete($this->versionPath);
    }

    $checker = new UpdateChecker;

    expect($checker->getCurrentVersion())->toBe('0.0.0');
});

test('it returns 0.0.0 when version file is empty', function () {
    File::put($this->versionPath, '   ');

    $checker = new UpdateChecker;

    expect($checker->getCurrentVersion())->toBe('0.0.0');
});

test('it treats the Development placeholder as 0.0.0', function () {
    File::put($this->versionPath, 'Development');

    $checker = new UpdateChecker;

    expect($checker->getCurrentVersion())->toBe('0.0.0');
});

test('it returns trimmed version from version file', function () {
    File::put($this->versionPath, " 1.2.3 \n");

    $checker = new UpdateChecker;

    expect($checker->getCurrentVersion())->toBe('1.2.3');
});

test('it strips the v prefix left by older releases', function () {
    File::put($this->versionPath, "v0.2.3\n");

    $checker = new UpdateChecker;

    expect($checker->getCurrentVersion())->toBe('0.2.3');
    expect(version_compare('0.2.4', $checker->getCurrentVersion(), '>'))->toBeTrue();
});

test('the version indicator hides the update badge on a hosted shop', function () {
    File::put($this->versionPath, '1.2.0');
    config(['app.hosted' => true]);

    $html = view('version-indicator')->render();

    expect($html)->toContain('v1.2.0')
        ->and($html)->not->toContain('href="'.route('filament.tenant.pages.update').'"');
});

test('the version indicator shows the update link on a self-hosted shop', function () {
    File::put($this->versionPath, '1.2.0');
    config(['app.hosted' => false]);

    $html = view('version-indicator')->render();

    expect($html)->toContain(route('filament.tenant.pages.update'));
});
