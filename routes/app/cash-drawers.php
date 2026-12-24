<?php

use App\Livewire\App\CashDrawers\Index;
use App\Livewire\App\CashDrawers\Show;
use Illuminate\Support\Facades\Route;

Route::get('cash-drawers', Index::class)->name('cash-drawers.index');
Route::get('cash-drawers/{record}', Show::class)->name('cash-drawers.show');
