<?php

use App\Livewire\App\Sellings\Index;
use App\Livewire\App\Sellings\Show;
use Illuminate\Support\Facades\Route;

Route::get('sellings', Index::class)->name('sellings.index');
Route::get('sellings/{record}', Show::class)->name('sellings.show');
