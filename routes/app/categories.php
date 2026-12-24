<?php

use App\Livewire\App\Categories\Form;
use App\Livewire\App\Categories\Index;
use Illuminate\Support\Facades\Route;

Route::get('categories', Index::class)->name('categories.index');
Route::get('categories/create', Form::class)->name('categories.create');
Route::get('categories/{record}/edit', Form::class)->whereNumber('record')->name('categories.edit');
