<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LoginController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/', [DashboardController::class, 'inventory'])->name('inventory');
    Route::get('/don-hang', [DashboardController::class, 'orders'])->name('orders');
    Route::get('/don-bi-tu-choi', [DashboardController::class, 'rejected'])->name('rejected');
    Route::get('/su-kien-bi-bo-qua', [DashboardController::class, 'skipped'])->name('skipped');
    Route::get('/canh-bao', [DashboardController::class, 'alerts'])->name('alerts');
    Route::get('/doanh-thu', [DashboardController::class, 'revenue'])->name('revenue');
});
