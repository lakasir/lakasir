<?php

use App\Livewire\App\Suppliers\Form;
use App\Livewire\App\Suppliers\Index;
use App\Livewire\App\Suppliers\Show;
use Illuminate\Support\Facades\Route;

Route::get('suppliers', Index::class)->name('suppliers.index');
Route::get('suppliers/create', Form::class)->name('suppliers.create');
Route::get('suppliers/{record}', Show::class)->name('suppliers.show');
Route::get('suppliers/{record}/edit', Form::class)->name('suppliers.edit');
