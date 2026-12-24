<?php

use App\Livewire\App\Vouchers\Form;
use App\Livewire\App\Vouchers\Index;
use App\Livewire\App\Vouchers\Show;
use Illuminate\Support\Facades\Route;

Route::get('vouchers', Index::class)->name('vouchers.index');
Route::get('vouchers/create', Form::class)->name('vouchers.create');
Route::get('vouchers/{record}', Show::class)->whereNumber('record')->name('vouchers.show');
Route::get('vouchers/{record}/edit', Form::class)->name('vouchers.edit');
