<?php

use App\Livewire\App\StockOpnames\Form;
use App\Livewire\App\StockOpnames\Index;
use App\Livewire\App\StockOpnames\Show;
use Illuminate\Support\Facades\Route;

Route::get('stock-opnames', Index::class)->name('stock-opnames.index');
Route::get('stock-opnames/create', Form::class)->name('stock-opnames.create');
Route::get('stock-opnames/{record}', Show::class)->whereNumber('record')->name('stock-opnames.show');
Route::get('stock-opnames/{record}/edit', Form::class)->whereNumber('record')->name('stock-opnames.edit');
