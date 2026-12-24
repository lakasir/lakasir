<?php

use App\Livewire\App\Purchasings\Form;
use App\Livewire\App\Purchasings\Index;
use App\Livewire\App\Purchasings\Show;
use Illuminate\Support\Facades\Route;

Route::get('purchasings', Index::class)->name('purchasings.index');
Route::get('purchasings/create', Form::class)->name('purchasings.create');
Route::get('purchasings/{record}', Show::class)->name('purchasings.show');
Route::get('purchasings/{record}/edit', Form::class)->name('purchasings.edit');
