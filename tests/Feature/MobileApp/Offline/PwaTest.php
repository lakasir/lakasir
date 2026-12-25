<?php

use App\Services\MobileApp\Offline\OfflineConfig;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

test('the service worker is served under /app with the /app scope, without a session', function () {
    $response = get('/app/sw.js')
        ->assertOk()
        ->assertHeader('Service-Worker-Allowed', '/app/')
        ->assertHeader('Content-Type', 'application/javascript; charset=utf-8');

    $script = $response->getContent();
    expect($script)->toContain('const SCOPE = "\\/app\\/"')
        ->and($script)->toContain('app-static-')
        ->and($script)->toContain('\\/app\\/offline')
        ->and($script)->toContain("addEventListener('sync'")
        ->and($script)->toContain('const SUCCESS_SHELL = "\\/app\\/pos\\/success\\/local"')
        ->and($script)->toContain('const warmPages');
});

test('the manifest starts on the cashier and is scoped to /app', function () {
    get('/app/manifest.webmanifest')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/manifest+json')
        ->assertJsonPath('start_url', '/app/pos')
        ->assertJsonPath('scope', '/app/')
        ->assertJsonPath('display', 'standalone');
});

test('the offline page and the ping answer without a session', function () {
    get('/app/offline')->assertOk()->assertSee('data-app-offline-page', false)->assertSee(route('app.pos', absolute: false), false)->assertDontSee('window.lakasirOffline', false);
    get('/app/offline/ping')->assertNoContent()->assertHeader('Cache-Control', 'no-store, private');
});

test('the /member service worker is left alone: the app registers its own worker under /app', function () {
    offlineLaneActingAs();

    expect(is_file(public_path('serviceworker.js')))->toBeTrue();

    get(route('app.pos'))->assertOk()->assertDontSee('serviceworker.js', false);

    $config = app(OfflineConfig::class)->toArray();
    expect($config['urls']['sw'])->toBe('/app/sw.js')
        ->and($config['swScope'])->toBe('/app/')
        ->and($config['scope'])->not->toBeNull();
});

test('a signed-in page does not leak the offline config to guests and other pages still need a session', function () {
    get('/app/pos')->assertRedirect(route('app.login'));
    get('/app/offline/snapshot')->assertRedirect(route('app.login'));
});
