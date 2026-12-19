<?php

use Illuminate\Support\Facades\Route;

test('the pwa manifest is cacheable', function () {
    $response = $this->get('/manifest.json');

    $response->assertOk();
    expect($response->headers->get('Cache-Control'))
        ->toContain('public')
        ->toContain('max-age=86400');
});

test('other responses keep their own cache headers', function () {
    Route::middleware('web')->get('/__cache-probe', fn () => response('ok')->header('Cache-Control', 'no-store'));

    $response = $this->get('/__cache-probe');

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});
