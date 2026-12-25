<?php

use App\Http\Controllers\PortalController;
use Illuminate\Support\Facades\Route;

Route::prefix('portal')->name('portal.')->group(function () {
    Route::post('/logout', [PortalController::class, 'logout'])->name('logout');

    Route::middleware('portal')->group(function () {
        Route::get('/', [PortalController::class, 'home'])->name('home');
    });
});
