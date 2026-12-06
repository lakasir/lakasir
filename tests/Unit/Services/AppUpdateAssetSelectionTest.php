<?php

use App\Services\AppUpdateService;

function appUpdateReleaseAssets(): array
{
    return [
        [
            'name' => 'lakasir-1.2.0-shared-hosting.zip',
            'browser_download_url' => 'https://example.test/shared.zip',
            'size' => 30,
            'digest' => 'sha256:'.str_repeat('b', 64),
        ],
        [
            'name' => 'lakasir-1.2.0.zip',
            'browser_download_url' => 'https://example.test/standard.zip',
            'size' => 20,
            'digest' => 'sha256:'.str_repeat('a', 64),
        ],
        [
            'name' => 'source-code.zip',
            'browser_download_url' => 'https://example.test/source.zip',
            'size' => 10,
            'digest' => 'sha256:'.str_repeat('c', 64),
        ],
    ];
}

test('picks the standard archive by name instead of position', function () {
    $asset = (new AppUpdateService)->resolveAsset(appUpdateReleaseAssets(), false);

    expect($asset)->not->toBeNull()
        ->and($asset['name'])->toBe('lakasir-1.2.0.zip');
});

test('picks the shared-hosting archive by name', function () {
    $asset = (new AppUpdateService)->resolveAsset(appUpdateReleaseAssets(), true);

    expect($asset)->not->toBeNull()
        ->and($asset['name'])->toBe('lakasir-1.2.0-shared-hosting.zip');
});

test('accepts a v prefixed archive name', function () {
    $assets = [
        ['name' => 'lakasir-v1.2.0.zip', 'browser_download_url' => 'https://example.test/standard.zip', 'size' => 20],
    ];

    expect((new AppUpdateService)->resolveAsset($assets, false)['name'])->toBe('lakasir-v1.2.0.zip');
});

test('returns null when no archive matches', function () {
    $assets = [
        ['name' => 'source-code.zip', 'browser_download_url' => 'https://example.test/source.zip', 'size' => 10],
        ['name' => 'lakasir-1.2.0-shared-hosting.zip', 'browser_download_url' => 'https://example.test/shared.zip', 'size' => 30],
    ];

    expect((new AppUpdateService)->resolveAsset($assets, false))->toBeNull();
});
