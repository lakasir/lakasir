<?php

use App\Livewire\App\Tables\Form;
use App\Livewire\App\Tables\Index;
use Illuminate\Support\Facades\Route;

Route::get('tables', Index::class)->name('tables.index');
Route::get('tables/create', Form::class)->name('tables.create');
Route::get('tables/{record}/edit', Form::class)->name('tables.edit');
