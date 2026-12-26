<?php

use App\Livewire\Onboard;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;


Route::get('/onboard', Onboard::class)->name('onboard');

Route::view('/offline', 'offline');

Route::get('/serviceworker.js', function () {
    return response()->file(public_path('serviceworker.js'), ['Content-Type' => 'application/javascript']);
});
