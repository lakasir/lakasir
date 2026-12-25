<?php

use App\Http\Controllers\MobileApp\Pos\CheckoutController;
use App\Http\Controllers\ShiftReminderController;
use App\Livewire\App\Pos\Cart;
use App\Livewire\App\Pos\Catalog;
use App\Livewire\App\Pos\History;
use App\Livewire\App\Pos\Payment;
use App\Livewire\App\Pos\Receipt;
use App\Livewire\App\Pos\Success;
use App\Livewire\App\Shift\Close;
use App\Livewire\App\Shift\Movement;
use App\Livewire\App\Shift\Open;
use App\Livewire\App\Shift\Report;
use Illuminate\Support\Facades\Route;

Route::get('pos', Catalog::class)->name('pos');
Route::get('pos/cart', Cart::class)->name('pos.cart');
Route::get('pos/payment', Payment::class)->name('pos.payment');
Route::post('pos/checkout', CheckoutController::class)->name('pos.checkout');
Route::get('pos/success/{record}', Success::class)->name('pos.success');
Route::get('pos/history', History::class)->name('pos.history');
Route::get('pos/history/{record}', Receipt::class)->name('pos.history.show');

Route::get('shift/open', Open::class)->name('shift.open');
Route::get('shift/close', Close::class)->name('shift.close');
Route::get('shift/movement', Movement::class)->name('shift.movement');
Route::get('shift/reminder', ShiftReminderController::class)->name('shift.reminder');
Route::get('shift/report/{record?}', Report::class)->name('shift.report');
