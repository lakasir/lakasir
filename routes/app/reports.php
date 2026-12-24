<?php

use App\Livewire\App\Reports\CashierReport;
use App\Livewire\App\Reports\Index;
use App\Livewire\App\Reports\ProductReport;
use App\Livewire\App\Reports\PurchasingReport;
use App\Livewire\App\Reports\SellingReport;
use Illuminate\Support\Facades\Route;

Route::get('reports', Index::class)->name('reports.index');
Route::get('reports/selling', SellingReport::class)->name('reports.selling');
Route::get('reports/product', ProductReport::class)->name('reports.product');
Route::get('reports/cashier', CashierReport::class)->name('reports.cashier');
Route::get('reports/purchasing', PurchasingReport::class)->name('reports.purchasing');
