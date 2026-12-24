<?php

use App\Livewire\App\Dashboard\Index;
use App\Livewire\App\Dashboard\More;
use Illuminate\Support\Facades\Route;

Route::get('/', Index::class)->name('dashboard');
Route::get('more', More::class)->name('more');
