<?php

use App\Livewire\App\Products\Form;
use App\Livewire\App\Products\Import;
use App\Livewire\App\Products\Index;
use App\Livewire\App\Products\PrintLabel;
use App\Livewire\App\Products\Show;
use Illuminate\Support\Facades\Route;

Route::get('products', Index::class)->name('products.index');
Route::get('products/create', Form::class)->name('products.create');
Route::get('products/import', Import::class)->name('products.import');
Route::get('products/{record}', Show::class)->whereNumber('record')->name('products.show');
Route::get('products/{record}/edit', Form::class)->whereNumber('record')->name('products.edit');
Route::get('products/{record}/label', PrintLabel::class)->whereNumber('record')->name('products.label');
