<?php

use App\Livewire\App\Receivables\Index;
use App\Livewire\App\Receivables\Show;
use Illuminate\Support\Facades\Route;

Route::get('receivables', Index::class)->name('receivables.index');
Route::get('receivables/{record}', Show::class)->name('receivables.show');
