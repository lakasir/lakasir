<?php

use App\Livewire\App\Profile\Edit;
use Illuminate\Support\Facades\Route;

Route::get('profile', Edit::class)->name('profile');
