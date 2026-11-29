<?php

use App\Http\Controllers\BillingSettingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'can:manage-users'])
    ->prefix('billing-settings')
    ->name('billing-settings.')
    ->group(function () {
        Route::get('/', [BillingSettingController::class, 'index'])->name('index');
        Route::put('/', [BillingSettingController::class, 'update'])
            ->middleware('throttle:20,1,billing-settings-1')
            ->name('update');
        Route::put('/login-screen', [BillingSettingController::class, 'updateLoginScreen'])
            ->middleware('throttle:20,1,billing-settings-2')
            ->name('login-screen');
        Route::put('/favicon', [BillingSettingController::class, 'updateFavicon'])
            ->middleware('throttle:10,1,billing-settings-3')
            ->name('favicon');
    });
