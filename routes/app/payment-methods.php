<?php

use App\Livewire\App\PaymentMethods\Form;
use App\Livewire\App\PaymentMethods\Index;
use App\Livewire\App\PaymentMethods\Show;
use Illuminate\Support\Facades\Route;

Route::get('payment-methods', Index::class)->name('payment-methods.index');
Route::get('payment-methods/create', Form::class)->name('payment-methods.create');
Route::get('payment-methods/{record}', Show::class)->whereNumber('record')->name('payment-methods.show');
Route::get('payment-methods/{record}/edit', Form::class)->name('payment-methods.edit');
