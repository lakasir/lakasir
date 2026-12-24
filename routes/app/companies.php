<?php

use App\Livewire\App\Companies\Form;
use App\Livewire\App\Companies\Index;
use App\Livewire\App\Companies\Switcher;
use Illuminate\Support\Facades\Route;

Route::get('companies', Index::class)->name('companies.index');
Route::get('companies/create', Form::class)->name('companies.create');
Route::get('companies/{record}/edit', Form::class)->name('companies.edit');
Route::get('shops/switch', Switcher::class)->name('shops.switch');
