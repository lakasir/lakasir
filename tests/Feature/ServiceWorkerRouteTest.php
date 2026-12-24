<?php

use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\get;

uses(RefreshDatabaseWithTenant::class);

test('the member panel service worker is served as javascript through laravel', function () {
    $response = get('/serviceworker.js');

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toStartWith('application/javascript')
        ->and($response->baseResponse->getFile()->getPathname())->toBe(public_path('serviceworker.js'));
});

test('the app service worker keeps its own scope', function () {
    get('/app/sw.js')
        ->assertOk()
        ->assertHeader('Service-Worker-Allowed', '/app/');
});
