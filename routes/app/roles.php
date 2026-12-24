<?php

use App\Livewire\App\Roles\Form;
use App\Livewire\App\Roles\Index;
use Illuminate\Support\Facades\Route;

Route::get('roles', Index::class)->name('roles.index');
Route::get('roles/create', Form::class)->name('roles.create');
Route::get('roles/{record}/edit', Form::class)->name('roles.edit');
