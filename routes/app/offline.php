<?php

use App\Http\Controllers\MobileApp\Offline\CashMovementController;
use App\Http\Controllers\MobileApp\Offline\ManifestController;
use App\Http\Controllers\MobileApp\Offline\OfflinePageController;
use App\Http\Controllers\MobileApp\Offline\PingController;
use App\Http\Controllers\MobileApp\Offline\ServerCartController;
use App\Http\Controllers\MobileApp\Offline\ServiceWorkerController;
use App\Http\Controllers\MobileApp\Offline\SnapshotController;
use App\Http\Controllers\MobileApp\Offline\SyncController;
use App\Http\Middleware\AuthenticateMobileApp;
use Illuminate\Support\Facades\Route;

Route::get('offline/snapshot', SnapshotController::class)->name('offline.snapshot');
Route::post('offline/sales', SyncController::class)->name('offline.sync');
Route::post('offline/cash-movements', CashMovementController::class)->name('offline.cash-movements');
Route::post('offline/cart/forget', ServerCartController::class)->name('offline.cart.forget');

Route::withoutMiddleware(AuthenticateMobileApp::class.':web')->group(function () {
    Route::get('sw.js', ServiceWorkerController::class)->name('offline.sw');
    Route::get('manifest.webmanifest', ManifestController::class)->name('offline.manifest');
    Route::get('offline', OfflinePageController::class)->name('offline.page');
    Route::get('offline/ping', PingController::class)->name('offline.ping');
});
