<?php

use App\Livewire\App\Settings\Channel;
use App\Livewire\App\Settings\General;
use App\Livewire\App\Settings\Printer;
use App\Livewire\App\Settings\Update;
use Illuminate\Support\Facades\Route;

Route::get('settings/general', General::class)->name('settings.general');
Route::get('settings/channel', Channel::class)->name('settings.channel');
Route::get('settings/printer', Printer::class)->name('settings.printer');
Route::get('settings/update', Update::class)->name('settings.update');
