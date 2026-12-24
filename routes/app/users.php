<?php

use App\Livewire\App\Users\Form;
use App\Livewire\App\Users\Index;
use Illuminate\Support\Facades\Route;

Route::get('users', Index::class)->name('users.index');
Route::get('users/create', Form::class)->name('users.create');
Route::get('users/{record}/edit', Form::class)->name('users.edit');
