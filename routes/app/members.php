<?php

use App\Livewire\App\Members\Form;
use App\Livewire\App\Members\Index;
use App\Livewire\App\Members\Show;
use Illuminate\Support\Facades\Route;

Route::get('members', Index::class)->name('members.index');
Route::get('members/create', Form::class)->name('members.create');
Route::get('members/{record}', Show::class)->name('members.show');
Route::get('members/{record}/edit', Form::class)->name('members.edit');
