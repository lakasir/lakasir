<?php

use App\Livewire\App\Permissions\Index;
use Illuminate\Support\Facades\Route;

Route::get('permissions', Index::class)->name('permissions.index');
